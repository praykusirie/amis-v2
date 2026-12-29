<?php

namespace App\Modules\Assessment\Support;

use App\Models\User;
use App\Modules\Assessment\Models\ReportComment;
use App\Modules\Assessment\Models\SubjectComment;
use App\Modules\Assessment\Services\CardLock;
use App\Modules\Assessment\Services\CommentFreeze;
use App\Modules\Assessment\Services\EntryLockedException;
use App\Modules\Core\Models\CurrentLevelTerm;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Subject;

/**
 * What the two comment pages show: the current term of the class's level (no pickers), the classes and subjects the
 * user may write for (the same MarkAccess rules the save uses), and the stored comment of each student with its version.
 * Reads only. Subject comments are secondary only, so the subject page lists no primary class.
 */
class CommentGrid
{
    /**
     * @return array{classes: list<array<string, mixed>>, note: string|null, term: array<string, mixed>|null, grid: array<string, mixed>}
     */
    public function build(User $user, bool $subjectKind, ?int $classId, ?int $subjectId): array
    {
        $current = CurrentLevelTerm::pluck('level_term_id', 'level');
        $terms = LevelTerm::with('term')->whereIn('id', $current->values())->get()->keyBy('level');
        $years = $terms->map(fn (LevelTerm $t) => (int) $t->term->academic_year_id);
        $access = $years->map(fn (int $year) => new MarkAccess($user, $year));

        $classes = SchoolClass::with('yearGroup.section')->where('is_active', true)->get()
            ->sortBy(fn (SchoolClass $c) => [$c->yearGroup->sort_order, $c->stream])->values();
        $subjects = $subjectKind ? Subject::where('is_active', true)->orderBy('name')->get()->groupBy('section_id') : collect();

        $list = [];
        $models = [];
        foreach ($classes as $class) {
            $level = EntryKinds::level($class->yearGroup->section->code);
            $mark = $access->get($level);
            if ($mark === null || ($subjectKind && $level === 'primary')) {
                continue;
            }
            $open = $subjectKind
                ? $subjects->get($class->yearGroup->section_id, collect())->filter(fn (Subject $s) => $mark->canEnter($class, $s))->values()
                : null;
            if ($subjectKind ? $open->isEmpty() : ! $mark->canWriteOverallComment($class)) {
                continue;
            }
            $models[$class->id] = $class;
            $list[] = ['id' => $class->id, 'name' => trim($class->yearGroup->name.' '.$class->stream), 'level' => $level]
                + ($subjectKind ? ['subjects' => $open->map(fn (Subject $s) => ['id' => $s->id, 'name' => $s->name])->all()] : []);
        }

        $class = $classId === null ? null : ($models[$classId] ?? null);
        $term = $class === null ? null : $terms->get(EntryKinds::level($class->yearGroup->section->code));
        $offered = $subjectKind && $class !== null ? (collect($list)->firstWhere('id', $class->id)['subjects'] ?? []) : [];
        $subjectModel = $subjectKind && $subjectId !== null && collect($offered)->contains('id', $subjectId) ? Subject::find($subjectId) : null;

        return [
            'classes' => $list,
            'note' => $list === [] ? 'You have no classes to write comments for this term. Ask an administrator.' : null,
            'term' => $term === null ? null : ['id' => $term->id],
            'grid' => $class === null || $term === null || ($subjectKind && $subjectModel === null)
                ? $this->empty('no_selection', $subjectKind ? 'Choose a class and a subject.' : 'Choose a class.')
                : $this->sheet($user, $term, $class, $subjectModel),
        ];
    }

    /** @return array<string, mixed> */
    private function sheet(User $user, LevelTerm $term, SchoolClass $class, ?Subject $subject): array
    {
        $level = EntryKinds::level($class->yearGroup->section->code);
        $ids = $subject === null
            ? MarkRoster::classStudentIds($class, (int) $term->term->academic_year_id)
            : MarkRoster::studentIds($class, $subject, (int) $term->term->academic_year_id);

        $editable = true;
        $message = null;
        try {
            // The same two checks a save makes: the entry window, then the release lock (which stays until the report card lock replaces it).
            app(CommentFreeze::class)->assertWritable($term->id, $user, []);
            app(CardLock::class)->assertWritable($term->id, (int) $class->yearGroup->section_id, []);
        } catch (EntryLockedException $e) {
            [$editable, $message] = [false, $e->getMessage()];
        }
        if ($ids === []) {
            return $this->empty('no_students', 'No students are on this class list.');
        }

        $locked = app(CardLock::class)->lockedForGrid($term->id, (int) $class->yearGroup->section_id, $ids);
        [$min, $max] = CommentLimits::overall($level);
        $stored = $subject === null
            ? ReportComment::where('level_term_id', $term->id)->whereIn('student_id', $ids)->get()->keyBy('student_id')
            : SubjectComment::where(['level_term_id' => $term->id, 'subject_id' => $subject->id])->whereIn('student_id', $ids)->get()->keyBy('student_id');

        return [
            'state' => 'ready', 'message' => $message, 'editable' => $editable, 'level' => $level,
            'limits' => ['notes_min' => $min, 'notes_max' => $max, 'field_max' => CommentLimits::FIELD_MAX],
            'students' => Student::whereIn('id', $ids)->orderBy('last_name')->orderBy('first_name')->get()->map(function (Student $s) use ($stored, $subject, $locked) {
                $row = $stored->get($s->id);

                return [
                    'id' => $s->id, 'name' => $s->full_name, 'admission_number' => $s->admission_number, 'locked' => isset($locked[$s->id]),
                    'cell' => $row === null ? null : [
                        'version' => (int) $row->version,
                        'class_teacher_notes' => $subject === null ? $row->class_teacher_notes : null,
                        'strengths' => $row->strengths, 'areas_for_improvement' => $row->areas_for_improvement,
                        'auto_comment' => $row->auto_comment, 'comment_rule_id' => $row->comment_rule_id,
                    ],
                ];
            })->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function empty(string $state, string $message): array
    {
        return ['state' => $state, 'message' => $message, 'editable' => false, 'level' => null, 'limits' => null, 'students' => []];
    }
}
