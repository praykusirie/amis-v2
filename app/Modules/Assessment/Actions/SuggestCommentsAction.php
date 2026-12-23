<?php

namespace App\Modules\Assessment\Actions;

use App\Models\User;
use App\Modules\Assessment\Models\CommentRule;
use App\Modules\Assessment\Models\ReportComment;
use App\Modules\Assessment\Models\SchemeVersion;
use App\Modules\Assessment\Models\SubjectComment;
use App\Modules\Assessment\Services\CalculationService;
use App\Modules\Assessment\Services\CommentRuleRenderer;
use App\Modules\Assessment\Support\EntryKinds;
use App\Modules\Assessment\Support\MarkRoster;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Subject;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * A read-only suggestion per student, from the active comment rule of the grade: the overall grade for the class comment,
 * the subject's grade for a subject comment. It writes nothing and audits nothing; the teacher edits and saves it.
 * Who may ask is who may write the same comment, so a suggestion never shows a grade to someone who could not comment.
 */
class SuggestCommentsAction
{
    public function __construct(private CalculationService $results, private CommentRuleRenderer $renderer) {}

    /**
     * @param  array{level_term_id: int|string, class_id: int|string, subject_id?: int|string|null, student_ids: list<int|string>}  $data
     * @return array<int, array{rule_id: int|null, text: string|null, grade: string|null}> student id => suggestion; text is null when there is none
     */
    public function execute(array $data, User $actor): array
    {
        $levelTerm = LevelTerm::with('term')->findOrFail((int) $data['level_term_id']);
        $class = SchoolClass::with('yearGroup.section')->findOrFail((int) $data['class_id']);
        $subject = isset($data['subject_id']) ? Subject::findOrFail((int) $data['subject_id']) : null;
        $yearId = (int) $levelTerm->term->academic_year_id;
        $section = $class->yearGroup->section;

        $gate = Gate::forUser($actor);
        $subject === null
            ? $gate->authorize('writeOverall', [ReportComment::class, $class, $yearId])
            : $gate->authorize('writeSubject', [SubjectComment::class, $class, $subject, $yearId]);

        if ($levelTerm->level !== EntryKinds::level($section->code)) {
            $this->refuse('class_id', 'This class does not use this term.');
        }
        if ($subject !== null) {
            if (EntryKinds::level($section->code) === 'primary') {
                $this->refuse('class_id', 'Subject comments are not used in primary classes. Write the class comment instead.');
            }
            if ($subject->section_id !== $section->id || ! $subject->is_active) {
                $this->refuse('subject_id', 'This subject is not taught in this class.');
            }
        }

        $roster = array_flip($subject === null ? MarkRoster::classStudentIds($class, $yearId) : MarkRoster::studentIds($class, $subject, $yearId));
        $ids = array_values(array_unique(array_map('intval', $data['student_ids'])));
        if (collect($ids)->contains(fn (int $id) => ! isset($roster[$id]))) {
            $this->refuse('student_ids', 'A student is not on this class list.');
        }

        $results = $this->results->results($levelTerm->id, $ids);
        $overalls = $subject === null ? $this->results->overallsFrom($results) : [];
        $names = Student::whereIn('id', $ids)->pluck('first_name', 'id');
        $scales = SchemeVersion::whereIn('id', collect($results)->flatten(1)->pluck('scheme_version_id')->filter()->unique())->pluck('grade_scale_id', 'id');

        $rules = CommentRule::whereIn('grade_scale_id', $scales->unique())->where('is_active', true)->get()
            ->keyBy(fn (CommentRule $r) => "{$r->grade_scale_id}:{$r->grade_label}");

        // "{subject}" in a whole-report rule has no single subject, so it reads "all subjects".
        $subjectName = $subject === null ? 'all subjects' : $subject->name;

        $out = [];
        foreach ($ids as $id) {
            $mine = $results[$id] ?? [];
            $grade = $subject === null ? ($overalls[$id]['grade'] ?? null) : ($mine[$subject->id]['grade'] ?? null);
            $versionId = $subject === null
                ? collect($mine)->pluck('scheme_version_id')->filter()->max()
                : ($mine[$subject->id]['scheme_version_id'] ?? null);
            $scaleId = $versionId === null ? null : ($scales[$versionId] ?? null);
            $rule = $scaleId === null || $grade === null ? null : $rules->get("{$scaleId}:{$grade}");

            $out[$id] = [
                'grade' => $grade,
                'rule_id' => $rule?->id,
                'text' => $rule === null ? null : $this->renderer->render($rule, (string) ($names[$id] ?? ''), $subjectName, (string) $grade),
            ];
        }

        return $out;
    }

    private function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
