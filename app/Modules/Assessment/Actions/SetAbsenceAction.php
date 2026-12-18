<?php

namespace App\Modules\Assessment\Actions;

use App\Models\User;
use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Assessment\Models\NumericScore;
use App\Modules\Assessment\Models\SchemeReportSubject;
use App\Modules\Assessment\Support\MarkAccess;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\StudentSubject;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Services\AuditService;
use Illuminate\Database\Eloquent\Collection;

class SetAbsenceAction extends MarkWriteAction
{
    /**
     * Marks a student absent for one assessment in every report subject of the class, or removes it.
     * Absence only fills cells with no mark: a typed mark is never touched, and removing absence
     * clears only cells that are still absent. A typed score later replaces an absence through the
     * normal save. Same period window and term rules as entering marks.
     *
     * @param  array<string, mixed>  $data  level_term_id, class_id, subject_id (optional: the one on screen), student_id, component_id, absent
     * @return array{cells: list<array<string, mixed>>, rows: list<array<string, mixed>>}
     */
    public function execute(array $data, User $actor): array
    {
        $data = $this->withoutUnreadableSubject($data, $actor);
        $studentId = (int) $data['student_id'];
        $componentId = (int) $data['component_id'];
        $absent = (bool) $data['absent'];
        $data['cells'] = [['student_id' => $studentId, 'component_id' => $componentId]];

        return $this->run($data, $actor, function (LevelTerm $term, LevelTermScheme $link, Collection $components, User $actor, ?Subject $shown) use ($studentId, $componentId, $absent): array {
            $subjectIds = SchemeReportSubject::where('scheme_version_id', $link->scheme_version_id)->pluck('subject_id');
            $subjects = Subject::whereIn('id', $subjectIds)->where('is_active', true)->get();
            // An optional subject belongs only to the students who take it.
            $taken = StudentSubject::where('student_id', $studentId)->where('academic_year_id', $term->term->academic_year_id)->whereIn('subject_id', $subjects->where('is_optional', true)->pluck('id'))->pluck('subject_id')->flip();
            $ids = $subjects->filter(fn (Subject $s) => ! $s->is_optional || $taken->has($s->id))->pluck('id');

            $where = ['student_id' => $studentId, 'level_term_id' => $term->id, 'scheme_component_id' => $componentId];
            $rows = NumericScore::where($where)->whereIn('subject_id', $ids)->lockForUpdate()->get()->keyBy('subject_id');

            $changed = $absent ? $this->markAbsent($rows, $ids, $where, $actor) : $this->removeAbsence($rows, $actor);
            if ($changed && $absent) {
                $this->lockLink($link, $actor);
            }

            if ($shown === null) {
                $now = NumericScore::where($where)->whereIn('subject_id', $ids)->where('status', 'absent')->exists();

                return [['student_id' => $studentId, 'component_id' => $componentId, 'status' => $now ? 'absent' : 'present']];
            }
            $row = NumericScore::with('enteredBy')->where($where)->where('subject_id', $shown->id)->first();

            return [$this->cell($studentId, $componentId, $row)];
        }, 'markAbsence');
    }

    /**
     * The shown subject only adds that subject's cell to the answer. A person who may not enter that subject
     * (a homeroom teacher) gets the class-wide answer, so absence never reads another teacher's marks.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function withoutUnreadableSubject(array $data, User $actor): array
    {
        if (isset($data['subject_id'])) {
            $class = SchoolClass::with('yearGroup.section')->find((int) $data['class_id']);
            $subject = Subject::find((int) $data['subject_id']);
            $year = LevelTerm::with('term')->find((int) $data['level_term_id'])?->term->academic_year_id;
            if (! $class || ! $subject || ! $year || ! (new MarkAccess($actor, (int) $year))->canEnter($class, $subject)) {
                unset($data['subject_id']);
            }
        }

        return $data;
    }

    /**
     * @param  Collection<int, NumericScore>|\Illuminate\Support\Collection<int, NumericScore>  $rows
     * @param  \Illuminate\Support\Collection<int, int>  $ids
     * @param  array<string, int>  $where
     */
    private function markAbsent($rows, $ids, array $where, User $actor): bool
    {
        $missing = $ids->reject(fn ($id) => $rows->has($id))->values();
        $empty = $rows->filter(fn (NumericScore $r) => $r->status === 'not_entered');
        $before = $empty->keyBy('id')->map(fn (NumericScore $r) => $this->snapshot($r));

        $created = $this->insertMissing($missing, $where, $actor);
        if ($empty->isNotEmpty()) {
            NumericScore::whereIn('id', $empty->pluck('id'))->where('status', 'not_entered')
                ->increment('version', 1, ['status' => 'absent', 'value' => null, 'entered_by' => $actor->id, 'updated_at' => now()]);
        }
        foreach ($empty as $row) {
            AuditService::log($actor, 'numeric_score.absence_set', NumericScore::class, $row->id, $before[$row->id], $this->snapshot($row->fresh()));
        }

        return $created || $empty->isNotEmpty();
    }

    /** @param  \Illuminate\Support\Collection<int, NumericScore>|Collection<int, NumericScore>  $rows */
    private function removeAbsence($rows, User $actor): bool
    {
        $absent = $rows->filter(fn (NumericScore $r) => $r->status === 'absent');
        $before = $absent->keyBy('id')->map(fn (NumericScore $r) => $this->snapshot($r));
        if ($absent->isEmpty()) {
            return false;
        }

        NumericScore::whereIn('id', $absent->pluck('id'))->where('status', 'absent')
            ->increment('version', 1, ['status' => 'not_entered', 'entered_by' => $actor->id, 'updated_at' => now()]);
        foreach ($absent as $row) {
            AuditService::log($actor, 'numeric_score.absence_removed', NumericScore::class, $row->id, $before[$row->id], $this->snapshot($row->fresh()));
        }

        return true;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, int>  $subjectIds
     * @param  array<string, int>  $where
     */
    private function insertMissing($subjectIds, array $where, User $actor): bool
    {
        if ($subjectIds->isEmpty()) {
            return false;
        }
        $now = now();
        // A cell someone saved since the read above is skipped, never overwritten.
        $inserted = NumericScore::insertOrIgnore($subjectIds->map(fn (int $id) => $where + [
            'subject_id' => $id, 'value' => null, 'status' => 'absent', 'version' => 1, 'entered_by' => $actor->id,
            'created_at' => $now, 'updated_at' => $now,
        ])->all());
        foreach (NumericScore::where($where)->whereIn('subject_id', $subjectIds)->where('status', 'absent')->where('entered_by', $actor->id)->where('version', 1)->get() as $row) {
            AuditService::log($actor, 'numeric_score.absence_set', NumericScore::class, $row->id, null, $this->snapshot($row));
        }

        return $inserted > 0;
    }

    /** @return array<string, mixed> */
    private function snapshot(NumericScore $row): array
    {
        return $row->only(['student_id', 'subject_id', 'level_term_id', 'scheme_component_id', 'value', 'status', 'version']);
    }

    /** @return array<string, mixed> */
    private function cell(int $studentId, int $componentId, ?NumericScore $row): array
    {
        $status = match ($row?->status) {
            'absent' => 'absent',
            'entered' => 'entered',
            default => 'present',
        };

        return [
            'student_id' => $studentId, 'component_id' => $componentId, 'status' => $status,
            'value' => $row?->status === 'entered' ? (int) round((float) $row->value) : null,
            'version' => (int) ($row->version ?? 0), 'by' => $row?->enteredBy?->name, 'at' => $row?->updated_at?->toIso8601String(),
        ];
    }
}
