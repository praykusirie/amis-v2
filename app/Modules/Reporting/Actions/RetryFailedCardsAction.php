<?php

namespace App\Modules\Reporting\Actions;

use App\Models\User;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Services\AuditService;
use App\Modules\Reporting\Jobs\GenerateClassReportCardsJob;
use App\Modules\Reporting\Models\ReportCardBatch;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

/** Puts only the FAILED pupils of a batch back to pending and runs it again from the start of its list. Cards already done are not touched. */
class RetryFailedCardsAction
{
    public function execute(ReportCardBatch $batch, User $actor): ReportCardBatch
    {
        Gate::forUser($actor)->authorize('retry', $batch);

        $fresh = DB::transaction(function () use ($batch, $actor): ReportCardBatch {
            // The class row first, as the start action does, so a retry and a new Generate cannot both start a run for the class.
            SchoolClass::whereKey($batch->class_id)->lockForUpdate()->firstOrFail();
            $row = ReportCardBatch::whereKey($batch->id)->lockForUpdate()->firstOrFail();
            if ($row->isActive() && ! $row->isStale()) {
                throw new InvalidArgumentException('This run is still going.');
            }
            $other = ReportCardBatch::where('class_id', $row->class_id)->where('level_term_id', $row->level_term_id)->whereKeyNot($row->id)->whereIn('status', ['queued', 'running'])->exists();
            if ($other) {
                throw new InvalidArgumentException('Another run is going on for this class.');
            }
            $failed = $row->items()->where('state', 'failed')->count();
            $pending = $row->items()->where('state', 'pending')->count();
            // A run whose cards are all made but whose zip failed has nothing failed or pending: it only needs the last step again.
            $zipOnly = $row->status === 'failed' && $row->zip_path === null;
            if ($failed + $pending === 0 && ! $zipOnly) {
                throw new InvalidArgumentException('Nothing to retry for this run.');
            }
            $row->items()->where('state', 'failed')->update(['state' => 'pending', 'failure_code' => null]);
            // The person who retries now owns the run: the job checks THEIR access, and the new card versions are theirs.
            $row->update(['status' => 'queued', 'failure_code' => null, 'failed' => 0, 'cursor' => 0, 'finished_at' => null, 'requested_by' => $actor->id]);
            AuditService::log($actor, 'report_card.batch_retried', ReportCardBatch::class, $row->id, null, [
                'class_id' => $row->class_id, 'level_term_id' => $row->level_term_id, 'retried' => $failed, 'pending' => $pending,
            ]);

            return $row;
        });
        GenerateClassReportCardsJob::dispatch($fresh->id);

        return $fresh;
    }
}
