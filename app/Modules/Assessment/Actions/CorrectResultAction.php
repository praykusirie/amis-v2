<?php

namespace App\Modules\Assessment\Actions;

use App\Models\User;
use App\Modules\Assessment\Actions\Concerns\LocksTermLink;
use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Assessment\Models\NumericScore;
use App\Modules\Assessment\Models\ResultCorrection;
use App\Modules\Assessment\Models\ResultRelease;
use App\Modules\Assessment\Models\ResultSnapshot;
use App\Modules\Assessment\Models\SchemeComponent;
use App\Modules\Assessment\Models\SchemeReportSubject;
use App\Modules\Assessment\Services\CalculationService;
use App\Modules\Assessment\Services\MarkConflictException;
use App\Modules\Assessment\Support\MarkInput;
use App\Modules\Assessment\Support\MarkRoster;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Services\AuditService;
use App\Modules\Reporting\Models\ReportCard;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

/**
 * A correction after release, the only door to a released mark: new component marks for one pupil and one subject, a reason, and
 * the next snapshot version, all in ONE transaction, so the live scores and the newest snapshot cannot disagree. Old versions stay.
 * Each cell carries the version the page showed (compare and swap); a stale cell refuses the whole correction. The audit row holds
 * ids and counts only: the old and new marks live in result_corrections. A withdrawn release is corrected the same way: parents
 * see nothing either way, and the next release shows the latest version.
 */
class CorrectResultAction
{
    use LocksTermLink;

    private const STATUSES = ['active', 'promoted', 'repeated', 'graduated'];

    public function __construct(private CalculationService $calculation, private WriteSnapshotsAction $writer) {}

    /**
     * @param  array<string, mixed>  $data  level_term_id, student_id, subject_id, reason, cells[component_id, value, version]
     * @return ResultSnapshot|null the new version, or null when every cell already holds the sent value (a resend)
     *
     * @throws MarkConflictException
     */
    public function execute(array $data, User $actor): ?ResultSnapshot
    {
        $levelTerm = LevelTerm::with('term')->findOrFail((int) $data['level_term_id']);
        $subject = Subject::with('section')->findOrFail((int) $data['subject_id']);
        Gate::forUser($actor)->authorize('correct', [ResultCorrection::class, $levelTerm, $subject->section]);

        $reason = trim((string) ($data['reason'] ?? ''));
        if (mb_strlen($reason) < 10) {
            $this->refuse('reason', 'Give a reason of at least 10 characters.');
        }
        $marks = [];
        foreach ($data['cells'] as $cell) {
            $componentId = (int) $cell['component_id'];
            if (isset($marks[$componentId])) {
                $this->refuse('cells', 'The same mark was sent twice. Nothing was corrected.');
            }
            try {
                $mark = MarkInput::parse($cell['value'] ?? null);
            } catch (InvalidArgumentException $e) {
                $this->refuse('cells', $e->getMessage());
            }
            if ($mark === null) {
                $this->refuse('cells', 'A correction needs a mark between 0 and 100 in every row it sends.');
            }
            $marks[$componentId] = ['value' => $mark, 'version' => (int) $cell['version']];
        }
        if ($marks === []) {
            $this->refuse('cells', 'Change at least one mark.');
        }

        return DB::transaction(function () use ($levelTerm, $subject, $data, $actor, $reason, $marks): ?ResultSnapshot {
            // The policy read the user it was given: ask again with the roles and the active flag as they are now.
            $fresh = User::whereKey($actor->id)->sharedLock()->first();
            if ($fresh === null || ! $fresh->is_active) {
                throw new AuthorizationException;
            }
            Gate::forUser($fresh)->authorize('correct', [ResultCorrection::class, $levelTerm, $subject->section]);

            $release = ResultRelease::where(['level_term_id' => $levelTerm->id, 'section_id' => $subject->section_id])->sharedLock()->first();
            if ($release === null || $release->status !== 'released') {
                $this->refuse('cells', 'These results are not released. Change the marks on the marks page.');
            }

            $studentId = (int) $data['student_id'];
            $yearId = (int) $levelTerm->term->academic_year_id;
            $class = $this->classOf($studentId, $subject, $yearId);
            if ($class === null || ! in_array($studentId, MarkRoster::studentIds($class, $subject, $yearId), true)) {
                $this->refuse('student_id', 'This pupil is not on the class list for this subject.');
            }
            $link = LevelTermScheme::where(['level_term_id' => $levelTerm->id, 'year_group_id' => $class->year_group_id, 'entry_kind' => 'numeric'])->sharedLock()->first();
            if ($link === null) {
                $this->refuse('cells', 'This class has no scheme in this term.');
            }
            $components = SchemeComponent::where('scheme_version_id', $link->scheme_version_id)->get()->keyBy('id');
            if (array_diff_key($marks, $components->all()) !== []) {
                $this->refuse('cells', 'A column is not part of this term\'s scheme. Reload the page. Nothing was corrected.');
            }
            $reportSubjects = SchemeReportSubject::where('scheme_version_id', $link->scheme_version_id)->pluck('subject_id');
            if ($reportSubjects->isNotEmpty() && ! $reportSubjects->contains($subject->id)) {
                $this->refuse('subject_id', 'This subject does not take marks in this scheme.');
            }

            $where = ['student_id' => $studentId, 'subject_id' => $subject->id, 'level_term_id' => $levelTerm->id];
            $stored = NumericScore::where($where)->whereIn('scheme_component_id', array_keys($marks))->lockForUpdate()->get()->keyBy('scheme_component_id');
            [$changes, $stale] = $this->compare($studentId, $marks, $stored, $components);
            if ($stale !== []) {
                throw new MarkConflictException($stale);
            }
            if ($changes === []) {
                return null;
            }
            foreach ($changes as $change) {
                $this->apply($where, $change, $stored->get($change['component_id']), $actor);
            }
            $this->lockLink($link, $actor);

            $live = $this->calculation->liveResults($levelTerm->id, [$studentId])[$studentId][$subject->id] ?? null;
            if ($live === null || $live['not_calculable'] || $live['mixed_versions'] || $live['scheme_version_id'] === null) {
                $this->refuse('cells', 'These marks cannot be turned into a result (they belong to more than one scheme version). Nothing was corrected.');
            }
            $version = (int) ResultSnapshot::where($where)->lockForUpdate()->pluck('snapshot_version')->max() + 1;
            $snapshotId = $this->writer->writeVersion($levelTerm->id, $studentId, $subject->id, $live, $version, $actor->id);
            if ($snapshotId === null) {
                throw new MarkConflictException([]);
            }
            ResultCorrection::create(['result_snapshot_id' => $snapshotId, 'reason' => $reason, 'changes' => $changes, 'corrected_by' => $actor->id]);
            // An approved or published report card of this pupil now shows older marks: flag it for re-approval (4d).
            ReportCard::flagStale($studentId, $levelTerm->id);
            AuditService::log($actor, 'results.corrected', ResultSnapshot::class, $snapshotId, null, [
                'level_term_id' => $levelTerm->id, 'section_id' => $subject->section_id, 'snapshot_version' => $version,
                'cells_changed' => count($changes), 'reason_length' => mb_strlen($reason),
            ]);

            return ResultSnapshot::findOrFail($snapshotId);
        }, 3);
    }

    /**
     * @param  array<int, array{value: int, version: int}>  $marks
     * @param  Collection<int, NumericScore>  $stored
     * @param  Collection<int, SchemeComponent>  $components
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>} the cells that change, and the stored cells that are newer than the page
     */
    private function compare(int $studentId, array $marks, $stored, $components): array
    {
        $changes = [];
        $stale = [];
        foreach ($marks as $componentId => $sent) {
            $current = $stored->get($componentId);
            $held = $current !== null && $current->status === 'entered' ? (int) round((float) $current->value) : null;
            if ($held === $sent['value']) {
                continue; // a resend: the stored mark is already this one
            }
            if ((int) ($current->version ?? 0) !== $sent['version']) {
                $stale[] = [
                    'student_id' => $studentId, 'component_id' => $componentId, 'status' => 'conflict',
                    'value' => $held, 'version' => (int) ($current->version ?? 0),
                ];

                continue;
            }
            $changes[] = ['component_id' => $componentId, 'label' => $components[$componentId]->label, 'old' => $held, 'new' => $sent['value']];
        }

        return [$changes, $stale];
    }

    /**
     * @param  array<string, int>  $where
     * @param  array<string, mixed>  $change
     */
    private function apply(array $where, array $change, ?NumericScore $current, User $actor): void
    {
        $cell = $where + ['scheme_component_id' => $change['component_id']];
        if ($current === null) {
            try {
                NumericScore::create($cell + ['value' => $change['new'], 'status' => 'entered', 'version' => 1, 'entered_by' => $actor->id]);
            } catch (UniqueConstraintViolationException) {
                throw new MarkConflictException([]);
            }

            return;
        }
        // The version was compared under the row lock above, so this swap cannot miss.
        NumericScore::whereKey($current->id)->where('version', $current->version)->update([
            'value' => $change['new'], 'status' => 'entered', 'version' => $current->version + 1, 'entered_by' => $actor->id,
        ]);
    }

    private function classOf(int $studentId, Subject $subject, int $academicYearId): ?SchoolClass
    {
        $classId = Enrollment::join('classes', 'classes.id', '=', 'student_enrollments.class_id')
            ->join('year_groups', 'year_groups.id', '=', 'classes.year_group_id')
            ->where('student_enrollments.student_id', $studentId)->where('student_enrollments.academic_year_id', $academicYearId)
            ->whereIn('student_enrollments.status', self::STATUSES)->where('year_groups.section_id', $subject->section_id)
            ->value('student_enrollments.class_id');

        return $classId === null ? null : SchoolClass::with('yearGroup')->find($classId);
    }
}
