<?php

namespace App\Modules\Assessment\Support;

use App\Models\User;
use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Assessment\Models\NumericScore;
use App\Modules\Assessment\Models\ResultCorrection;
use App\Modules\Assessment\Models\ResultRelease;
use App\Modules\Assessment\Models\ResultSnapshot;
use App\Modules\Assessment\Models\SchemeComponent;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\StudentSubject;
use App\Modules\Core\Models\Subject;
use Illuminate\Support\Facades\DB;

/**
 * What the correction page shows: the released terms the user may correct, a pupil search inside those sections, and for one
 * pupil and subject the current marks (with their versions), the latest result and the history of versions. Reads only.
 */
class CorrectionScreen
{
    private const STATUSES = ['active', 'promoted', 'repeated', 'graduated'];

    /** @return array<string, mixed> */
    public function build(User $user, ?int $termId, string $search, ?int $studentId, ?int $subjectId): array
    {
        $sections = VisibleSections::for($user)->filter(fn (Section $s) => $user->can('correct', [ResultCorrection::class, new LevelTerm(['level' => EntryKinds::level($s->code)]), $s]));
        $releases = ResultRelease::where('status', 'released')->whereIn('section_id', $sections->pluck('id'))->get();
        $terms = LevelTerm::with('term.academicYear')->whereIn('id', $releases->pluck('level_term_id')->unique())->get()
            ->sortByDesc(fn (LevelTerm $lt) => [$lt->term->academicYear->start_date->timestamp, $lt->term->sort_order, $lt->level])->values()->take(12);
        $term = $terms->firstWhere('id', $termId) ?? $terms->first();

        $out = [
            'terms' => $terms->map(fn (LevelTerm $lt) => ['id' => $lt->id, 'label' => $this->label($lt)])->all(),
            'selected' => $term === null ? null : ['id' => $term->id, 'label' => $this->label($term)],
            'search' => $search, 'pupils' => [], 'subjects' => [], 'detail' => null,
        ];
        if ($term === null) {
            return $out;
        }
        $sectionIds = $releases->where('level_term_id', $term->id)->pluck('section_id')->all();
        $yearId = (int) $term->term->academic_year_id;
        $out['pupils'] = mb_strlen($search) < 2 ? [] : $this->pupils($sectionIds, $yearId, $search);
        if ($studentId === null) {
            return $out;
        }
        $enrolment = $this->enrolment($studentId, $sectionIds, $yearId);
        if ($enrolment === null) {
            return $out;
        }
        $out['subjects'] = $this->subjects($studentId, (int) $enrolment->section_id, $yearId);
        if ($subjectId !== null && collect($out['subjects'])->contains('id', $subjectId)) {
            $out['detail'] = $this->detail($term, $studentId, $subjectId, (int) $enrolment->year_group_id, $enrolment);
        }

        return $out;
    }

    /**
     * @param  list<int>  $sectionIds
     * @return list<array<string, mixed>>
     */
    private function pupils(array $sectionIds, int $yearId, string $search): array
    {
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';

        $rows = DB::table('student_enrollments')->join('classes', 'classes.id', '=', 'student_enrollments.class_id')
            ->join('year_groups', 'year_groups.id', '=', 'classes.year_group_id')
            ->join('students', 'students.id', '=', 'student_enrollments.student_id')
            ->where('student_enrollments.academic_year_id', $yearId)->whereIn('student_enrollments.status', self::STATUSES)
            ->whereIn('year_groups.section_id', $sectionIds)
            ->where(fn ($q) => $q->where('students.first_name', 'like', $like)->orWhere('students.last_name', 'like', $like)->orWhere('students.admission_number', 'like', $like))
            ->orderBy('students.last_name')->orderBy('students.first_name')->limit(20)
            ->get(['students.id', 'students.first_name', 'students.last_name', 'students.admission_number', 'classes.id as class_id']);
        $classes = SchoolClass::with('yearGroup')->whereIn('id', $rows->pluck('class_id'))->get()->keyBy('id');

        return $rows->map(fn ($r) => [
            'id' => (int) $r->id, 'name' => "{$r->first_name} {$r->last_name}", 'admission_number' => $r->admission_number, 'class' => $classes[$r->class_id]->display_name,
        ])->values()->all();
    }

    /** @param  list<int>  $sectionIds */
    private function enrolment(int $studentId, array $sectionIds, int $yearId): ?object
    {
        return DB::table('student_enrollments')->join('classes', 'classes.id', '=', 'student_enrollments.class_id')
            ->join('year_groups', 'year_groups.id', '=', 'classes.year_group_id')
            ->join('students', 'students.id', '=', 'student_enrollments.student_id')
            ->where('student_enrollments.student_id', $studentId)->where('student_enrollments.academic_year_id', $yearId)
            ->whereIn('student_enrollments.status', self::STATUSES)->whereIn('year_groups.section_id', $sectionIds)
            ->first(['student_enrollments.*', 'year_groups.section_id', 'year_groups.id as year_group_id', 'students.first_name', 'students.last_name', 'students.admission_number']);
    }

    /** @return list<array{id: int, name: string}> */
    private function subjects(int $studentId, int $sectionId, int $yearId): array
    {
        $takes = StudentSubject::where('student_id', $studentId)->where('academic_year_id', $yearId)->pluck('subject_id')->flip();

        return Subject::where('section_id', $sectionId)->where('is_active', true)->orderBy('name')->get()
            ->filter(fn (Subject $s) => ! $s->is_optional || $takes->has($s->id))
            ->map(fn (Subject $s) => ['id' => (int) $s->id, 'name' => $s->name])->values()->all();
    }

    /** @return array<string, mixed>|null */
    private function detail(LevelTerm $term, int $studentId, int $subjectId, int $yearGroupId, object $enrolment): ?array
    {
        $link = LevelTermScheme::where(['level_term_id' => $term->id, 'year_group_id' => $yearGroupId, 'entry_kind' => 'numeric'])->first();
        if ($link === null) {
            return null;
        }
        $where = ['student_id' => $studentId, 'subject_id' => $subjectId, 'level_term_id' => $term->id];
        $scores = NumericScore::where($where)->get()->keyBy('scheme_component_id');
        $cells = SchemeComponent::where('scheme_version_id', $link->scheme_version_id)->orderBy('sort')->get()->map(function (SchemeComponent $c) use ($scores) {
            $score = $scores->get($c->id);

            return [
                'component_id' => (int) $c->id, 'label' => $c->label,
                'value' => $score?->status === 'entered' ? (int) round((float) $score->value) : null,
                'version' => (int) ($score->version ?? 0),
            ];
        })->values()->all();

        $snapshots = ResultSnapshot::where($where)->orderBy('snapshot_version')->get();
        $corrections = ResultCorrection::with('correctedBy:id,name')->whereIn('result_snapshot_id', $snapshots->pluck('id'))->get()->keyBy('result_snapshot_id');
        $history = $snapshots->map(function (ResultSnapshot $s) use ($corrections) {
            $correction = $corrections->get($s->id);

            return [
                'version' => $s->snapshot_version, 'at' => $s->created_at?->toIso8601String(),
                'by' => $correction?->correctedBy?->name, 'reason' => $correction?->reason, 'changes' => $correction === null ? [] : $correction->changes,
                'final' => $s->payload['final'] ?? null, 'grade' => $s->payload['grade'] ?? null,
            ];
        })->reverse()->values()->all();

        return [
            'student' => ['id' => $studentId, 'name' => "{$enrolment->first_name} {$enrolment->last_name}", 'admission_number' => $enrolment->admission_number, 'class' => SchoolClass::with('yearGroup')->find($enrolment->class_id)?->display_name],
            'subject_id' => $subjectId, 'cells' => $cells, 'history' => $history, 'latest' => $history[0] ?? null,
        ];
    }

    private function label(LevelTerm $lt): string
    {
        return "{$lt->term->academicYear->year_label}, {$lt->term->name}, ".ucfirst($lt->level);
    }
}
