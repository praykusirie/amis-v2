<?php

namespace App\Modules\Assessment\Actions;

use App\Models\User;
use App\Modules\Assessment\Models\ResultRelease;
use App\Modules\Assessment\Models\ResultSnapshot;
use App\Modules\Assessment\Support\ReleaseCounts;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Services\AuditService;
use Illuminate\Support\Facades\DB;

/**
 * The one flip from freezing to released: a single UPDATE, with the term flag, so parents never see a half-released section.
 * Called only by ReleaseSectionResultsAction (nothing to freeze) and the freeze job (after its last chunk); both have checked the right already.
 */
class CompleteReleaseAction
{
    /** @return bool false when the release is no longer freezing (withdrawn, already released, failed): nothing is changed */
    public function execute(int $releaseId): bool
    {
        return DB::transaction(function () use ($releaseId): bool {
            $release = ResultRelease::whereKey($releaseId)->lockForUpdate()->first();
            if ($release === null || $release->status !== 'freezing' || $release->withdrawn_at !== null) {
                return false;
            }
            $term = LevelTerm::whereKey($release->level_term_id)->lockForUpdate()->firstOrFail();
            $snapshots = ResultSnapshot::where('level_term_id', $term->id)->whereIn('subject_id', fn ($q) => $q->select('id')->from('subjects')->where('section_id', $release->section_id))->count();
            $unfrozen = ReleaseCounts::unfrozen($term->id, $release->section_id);

            $release->update([
                'status' => 'released', 'released_at' => now(), 'pupils_done' => $release->pupils_total,
                'snapshots_written' => $snapshots, 'skipped_not_calculable' => $unfrozen,
            ]);
            $term->update(['results_released' => true]);

            AuditService::log(User::find($release->released_by), 'results.released', ResultRelease::class, $release->id, null, [
                'level_term_id' => $term->id, 'section_id' => $release->section_id, 'results' => $snapshots, 'not_frozen' => $unfrozen,
            ]);

            return true;
        });
    }
}
