<?php

namespace App\Modules\Assessment\Services;

use App\Modules\Assessment\Models\NumericScore;
use App\Modules\Assessment\Models\ResultSnapshot;
use App\Modules\Assessment\Models\SchemeVersion;
use App\Modules\Assessment\Support\ResultCalculator;
use App\Modules\Assessment\Support\ResultType;
use App\Modules\Core\Models\Subject;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * The one way to read a result: the latest snapshot if there is one, otherwise computed from
 * the score rows. Takes many students at once and never queries per student.
 * No authorization here: callers pass only students the user may see.
 */
class CalculationService
{
    public function __construct(private ResultCalculator $calculator) {}

    /**
     * @param  list<int>  $studentIds
     * @return array<int, array<int, array<string, mixed>>> student id => subject id => result
     */
    public function results(int $levelTermId, array $studentIds): array
    {
        $results = [];
        foreach ($this->latest(ResultSnapshot::where('level_term_id', $levelTermId)->whereIn('student_id', $studentIds)) as $s) {
            $results[$s->student_id][$s->subject_id] = $this->frozen($s);
        }

        foreach ($this->liveResults($levelTermId, $studentIds) as $studentId => $subjects) {
            foreach ($subjects as $subjectId => $result) {
                $results[$studentId][$subjectId] ??= $result;
            }
        }

        return $results;
    }

    /**
     * Computed from the scores whatever snapshots exist: what a correction freezes as the next version.
     *
     * @param  list<int>  $studentIds
     * @return array<int, array<int, array<string, mixed>>> student id => subject id => result
     */
    public function liveResults(int $levelTermId, array $studentIds): array
    {
        $results = [];
        $scores = NumericScore::with('component.version.components', 'component.version.gradeScale.bands', 'component.version.scheme')
            ->where('level_term_id', $levelTermId)
            ->whereIn('student_id', $studentIds)
            ->get();

        foreach ($scores->groupBy(['student_id', 'subject_id']) as $studentId => $subjects) {
            foreach ($subjects as $subjectId => $rows) {
                $results[$studentId][$subjectId] = $this->computed($rows);
            }
        }

        return $results;
    }

    /**
     * Frozen results only: the latest snapshot per student and subject, and nothing computed. A pair with no snapshot is
     * absent. Reports read a released term through this, so a released result can never be recomputed.
     *
     * @param  list<int>  $studentIds
     * @return array<int, array<int, array<string, mixed>>> student id => subject id => result
     */
    public function frozenResults(int $levelTermId, array $studentIds): array
    {
        $results = [];
        foreach ($this->latest(ResultSnapshot::where('level_term_id', $levelTermId)->whereIn('student_id', $studentIds)) as $s) {
            $results[$s->student_id][$s->subject_id] = $this->frozen($s);
        }

        return $results;
    }

    /**
     * Overall average per student. Weighted schemes: mean of the whole-number finals.
     * Primary: mean of the Academic subjects' averages.
     *
     * @param  list<int>  $studentIds
     * @return array<int, array<string, mixed>> student id => final, grade, descriptor, mixed_versions, not_calculable
     */
    public function overalls(int $levelTermId, array $studentIds): array
    {
        return $this->overallsFrom($this->results($levelTermId, $studentIds));
    }

    /**
     * The overalls of results already in hand (live or frozen), so a frozen term never goes through results().
     *
     * @param  array<int, array<int, array<string, mixed>>>  $results  student id => subject id => result
     * @return array<int, array<string, mixed>>
     */
    public function overallsFrom(array $results): array
    {
        $all = collect($results)->flatMap(fn (array $subjects) => array_values($subjects));
        $versions = SchemeVersion::with('gradeScale.bands')->findMany($all->pluck('scheme_version_id')->filter()->unique());
        $academic = Subject::whereIn('id', collect($results)->flatMap(fn (array $s) => array_keys($s))->unique())
            ->where('subject_type', 'Academic')->pluck('id')->flip();

        $overalls = [];
        foreach ($results as $studentId => $subjects) {
            $primary = collect($subjects)->contains('result_type', ResultType::MEAN);
            $counted = $primary ? array_intersect_key($subjects, $academic->all()) : $subjects;
            $mixed = collect($counted)->contains('mixed_versions', true);
            $broken = collect($counted)->contains('not_calculable', true);
            $versionId = collect($counted)->pluck('scheme_version_id')->filter()->max();

            $overall = ['final' => null, 'grade' => null, 'descriptor' => null];
            if (! $mixed && ! $broken && $versionId !== null) {
                $bands = $this->bands($versions->find($versionId));
                $finals = array_column($counted, 'final');
                $overall = $primary
                    ? $this->calculator->primaryOverall($finals, $bands)
                    : $this->calculator->secondaryOverall($finals, $bands);
            }
            $overalls[$studentId] = $overall + ['mixed_versions' => $mixed, 'not_calculable' => $broken];
        }

        return $overalls;
    }

    /**
     * Frozen results only, for any number of children, in one query. A term or subject with no
     * snapshot is absent. Release records (3.8) will narrow this further when a release is withdrawn.
     *
     * @param  list<int>  $studentIds
     * @return array<int, array<int, array<int, array<string, mixed>>>> student => level term => subject => result
     */
    public function snapshotResults(array $studentIds): array
    {
        $results = [];
        foreach ($this->latest(ResultSnapshot::whereIn('student_id', $studentIds)) as $s) {
            $results[$s->student_id][$s->level_term_id][$s->subject_id] = $this->frozen($s);
        }
        ksort($results);

        return $results;
    }

    /**
     * Highest snapshot_version per student, subject and term.
     *
     * @param  Builder<ResultSnapshot>  $query
     * @return Collection<string, ResultSnapshot>
     */
    private function latest($query): Collection
    {
        return $query->orderBy('snapshot_version')->get()->toBase()
            ->keyBy(fn (ResultSnapshot $s) => "{$s->student_id}-{$s->subject_id}-{$s->level_term_id}");
    }

    /** @return array<string, mixed> */
    private function frozen(ResultSnapshot $snapshot): array
    {
        return [
            ...$snapshot->payload,
            'result_type' => $snapshot->result_type,
            'scheme_version_id' => $snapshot->scheme_version_id,
            'source' => 'snapshot',
            'mixed_versions' => false,
            'not_calculable' => false,
        ];
    }

    /**
     * The scheme version comes from the components the scores point at, not from the
     * student's current class. Marks under two versions are flagged, never added together.
     * A row the calculator refuses is flagged too, so one bad row cannot fail a whole class.
     *
     * @param  Collection<int, NumericScore>  $rows
     * @return array<string, mixed>
     */
    private function computed(Collection $rows): array
    {
        // Cleared cells carry no mark, so only the others say which version applies.
        $marked = $rows->where('status', '!=', 'not_entered');
        $live = $marked->isEmpty() ? $rows->take(1) : $marked;
        $version = $live->first()->component->version;
        $type = $version->scheme->result_type;

        $none = [
            'result_type' => $type, 'final' => null, 'card_value' => null, 'grade' => null, 'descriptor' => null,
            'scheme_version_id' => null, 'source' => 'computed', 'mixed_versions' => false, 'not_calculable' => false,
        ];
        if ($live->unique('component.scheme_version_id')->count() > 1) {
            return ['mixed_versions' => true] + $none;
        }

        $values = [];
        $absent = [];
        foreach ($live as $row) {
            if ($row->status === 'absent') {
                $absent[] = $row->component->key;
            } elseif ($row->status === 'entered') {
                $values[$row->component->key] = $row->value;
            }
        }

        try {
            $result = $this->calculator->calculate([
                'result_type' => $type,
                'missing_policy' => $version->missing_policy,
                'rounding_steps' => $version->rounding_steps,
                'components' => $version->components->sortBy('sort')->values()->toArray(),
                'bands' => $this->bands($version),
            ], $values, $absent);
        } catch (InvalidArgumentException $e) {
            report($e);

            return ['not_calculable' => true] + $none;
        }

        return $result + ['scheme_version_id' => $version->id, 'source' => 'computed', 'mixed_versions' => false, 'not_calculable' => false];
    }

    /** @return list<array<string, mixed>> */
    private function bands(SchemeVersion $version): array
    {
        return array_values($version->gradeScale->bands->toArray());
    }
}
