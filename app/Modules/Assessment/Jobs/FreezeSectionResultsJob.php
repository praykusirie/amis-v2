<?php

namespace App\Modules\Assessment\Jobs;

use App\Models\User;
use App\Modules\Assessment\Actions\CompleteReleaseAction;
use App\Modules\Assessment\Actions\WriteSnapshotsAction;
use App\Modules\Assessment\Models\ResultRelease;
use App\Modules\Assessment\Models\ResultSnapshot;
use App\Modules\Assessment\Services\CalculationService;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Services\AuditService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Freezes a section's results in chunks of 50 pupils who still have an unfrozen result, then flips the release in one update.
 * Idempotent and resumable: it only looks at pairs with no snapshot, so a rerun or a second job finds nothing to do. It stops
 * after BUDGET_SECONDS and queues itself again, so one run stays well under the cPanel worker's 50 s.
 */
class FreezeSectionResultsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const CHUNK = 50;

    public const BUDGET_SECONDS = 25;

    public int $tries = 1;

    public int $timeout = 240;

    /** @param  int  $afterStudentId  where this run starts; a pupil whose result cannot be frozen stays unfrozen, so the run moves on by id, never by "unfrozen" alone */
    public function __construct(private readonly int $releaseId, private readonly int $afterStudentId = 0, private readonly int $budgetSeconds = self::BUDGET_SECONDS) {}

    public function handle(CalculationService $calculation, WriteSnapshotsAction $writer, CompleteReleaseAction $complete): void
    {
        $started = microtime(true);
        $release = ResultRelease::find($this->releaseId);
        if ($release === null || $release->status !== 'freezing' || $release->withdrawn_at !== null) {
            return;
        }
        $cursor = $this->afterStudentId;
        $subjectIds = Subject::where('section_id', $release->section_id)->pluck('id')->map(fn ($id) => (int) $id)->all();

        do {
            $students = $this->nextStudents($release, $subjectIds, $cursor);
            if ($students === []) {
                $complete->execute($release->id);

                return;
            }
            $stillFreezing = DB::transaction(function () use ($release, $students, $subjectIds, $calculation, $writer): bool {
                // One chunk at a time per section: a second job waits here, then finds these pairs frozen.
                $row = ResultRelease::whereKey($release->id)->lockForUpdate()->first();
                if ($row === null || $row->status !== 'freezing' || $row->withdrawn_at !== null) {
                    return false;
                }
                $writer->write($release->level_term_id, $calculation->results($release->level_term_id, $students), $row->released_by, $subjectIds);
                $row->update([
                    'pupils_done' => min($row->pupils_total, $row->pupils_done + count($students)),
                    'snapshots_written' => $this->snapshotCount($release),
                ]);

                return true;
            });
            if (! $stillFreezing) {
                return;
            }
            $release->refresh();
            $cursor = max($students);
        } while (microtime(true) - $started < $this->budgetSeconds);

        self::dispatch($release->id, $cursor, $this->budgetSeconds);
    }

    public function failed(Throwable $e): void
    {
        $release = ResultRelease::find($this->releaseId);
        if ($release === null || $release->status !== 'freezing') {
            return;
        }
        $release->update(['status' => 'failed']);
        // No exception text: it can hold names or marks. The queue's failed_jobs row has it for the developer.
        AuditService::log(User::find($release->released_by), 'results.freeze_failed', ResultRelease::class, $release->id, null, [
            'level_term_id' => $release->level_term_id, 'section_id' => $release->section_id,
        ]);
    }

    /**
     * Next pupils after the cursor, in id order, that have a score row without a snapshot in this section.
     *
     * @param  list<int>  $subjectIds
     * @return list<int>
     */
    private function nextStudents(ResultRelease $release, array $subjectIds, int $after): array
    {
        return DB::table('numeric_scores as n')
            ->leftJoin('result_snapshots as s', fn ($j) => $j->on('s.student_id', '=', 'n.student_id')->on('s.subject_id', '=', 'n.subject_id')->on('s.level_term_id', '=', 'n.level_term_id'))
            ->where('n.level_term_id', $release->level_term_id)->where('n.student_id', '>', $after)->whereIn('n.subject_id', $subjectIds)->whereNull('s.id')
            ->distinct()->orderBy('n.student_id')->limit(self::CHUNK)->pluck('n.student_id')->map(fn ($id) => (int) $id)->all();
    }

    private function snapshotCount(ResultRelease $release): int
    {
        return ResultSnapshot::where('level_term_id', $release->level_term_id)
            ->whereIn('subject_id', fn ($q) => $q->select('id')->from('subjects')->where('section_id', $release->section_id))->count();
    }
}
