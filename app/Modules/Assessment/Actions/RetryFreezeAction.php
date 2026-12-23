<?php

namespace App\Modules\Assessment\Actions;

use App\Models\User;
use App\Modules\Assessment\Jobs\FreezeSectionResultsJob;
use App\Modules\Assessment\Models\ResultRelease;
use App\Modules\Core\Services\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

/** Starts the freeze job again for a release whose job failed, or whose job has not moved for 10 minutes (a lost queue message). */
class RetryFreezeAction
{
    public const STALE_MINUTES = 10;

    public function execute(ResultRelease $release, User $actor): ResultRelease
    {
        Gate::forUser($actor)->authorize('retry', $release);

        $fresh = DB::transaction(function () use ($release, $actor): ResultRelease {
            $row = ResultRelease::whereKey($release->id)->lockForUpdate()->firstOrFail();
            if ($row->withdrawn_at !== null || ! self::canRetry($row)) {
                throw new InvalidArgumentException('Nothing to retry for these results.');
            }
            $row->update(['status' => 'freezing', 'pupils_done' => 0]);
            AuditService::log($actor, 'results.freeze_retried', ResultRelease::class, $row->id, null, [
                'level_term_id' => $row->level_term_id, 'section_id' => $row->section_id,
            ]);

            return $row;
        });
        FreezeSectionResultsJob::dispatch($fresh->id);

        return $fresh;
    }

    public static function canRetry(ResultRelease $release): bool
    {
        return $release->withdrawn_at === null
            && ($release->status === 'failed' || ($release->status === 'freezing' && $release->updated_at->lt(now()->subMinutes(self::STALE_MINUTES))));
    }
}
