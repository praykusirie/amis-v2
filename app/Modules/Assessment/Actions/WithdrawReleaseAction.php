<?php

namespace App\Modules\Assessment\Actions;

use App\Models\User;
use App\Modules\Assessment\Models\ResultRelease;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Services\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

/** Hides a section's results from parents again. Snapshots stay as they are; releasing again shows them. */
class WithdrawReleaseAction
{
    public function execute(ResultRelease $release, string $reason, User $actor): ResultRelease
    {
        Gate::forUser($actor)->authorize('withdraw', $release);

        $reason = trim($reason);
        if (mb_strlen($reason) < 10) {
            throw new InvalidArgumentException('Give a reason of at least 10 characters.');
        }

        return DB::transaction(function () use ($release, $reason, $actor): ResultRelease {
            $term = LevelTerm::whereKey($release->level_term_id)->lockForUpdate()->firstOrFail();
            $fresh = ResultRelease::whereKey($release->id)->lockForUpdate()->firstOrFail();
            if ($fresh->withdrawn_at !== null || $fresh->status === 'failed') {
                throw new InvalidArgumentException('These results are not released.');
            }

            $fresh->update(['withdrawn_at' => now(), 'withdrawn_by' => $actor->id, 'withdraw_reason' => $reason]);
            // "Released" on the term means at least one section is out.
            $term->update(['results_released' => ResultRelease::visible()->where('level_term_id', $term->id)->exists(), 'updated_by' => $actor->id]);

            AuditService::log($actor, 'results.withdrawn', ResultRelease::class, $fresh->id, null, [
                'level_term_id' => $term->id, 'section_id' => $fresh->section_id, 'reason_length' => mb_strlen($reason),
            ]);

            return $fresh;
        });
    }
}
