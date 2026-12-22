<?php

namespace App\Modules\Assessment\Actions;

use App\Models\User;
use App\Modules\Assessment\Models\ResultRelease;
use App\Modules\Assessment\Models\ResultSnapshot;
use App\Modules\Assessment\Support\ReleaseCounts;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Services\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

/**
 * Releases one section's results of a closed level term. No completeness gate: missing marks are information only.
 * Until the freeze job (3.8b) exists, only a section whose results are all frozen can be released (the imported Term 1).
 */
class ReleaseSectionResultsAction
{
    public function execute(LevelTerm $levelTerm, Section $section, User $actor): ResultRelease
    {
        Gate::forUser($actor)->authorize('release', [ResultRelease::class, $levelTerm, $section]);

        return DB::transaction(function () use ($levelTerm, $section, $actor): ResultRelease {
            $term = LevelTerm::whereKey($levelTerm->id)->lockForUpdate()->firstOrFail();
            if ($term->status !== 'closed') {
                throw new InvalidArgumentException('Results can only be released for a closed term.');
            }
            $release = ResultRelease::where(['level_term_id' => $term->id, 'section_id' => $section->id])->lockForUpdate()->first();
            if ($release !== null && $release->withdrawn_at === null) {
                throw new InvalidArgumentException($release->status === 'freezing' ? 'These results are being frozen.' : 'These results are already released.');
            }
            $unfrozen = ReleaseCounts::unfrozen($term->id, $section->id);
            if ($unfrozen > 0) {
                throw new InvalidArgumentException('Some results of this section are not frozen yet, so it cannot be released.');
            }

            $again = $release !== null;
            $values = [
                'status' => 'released', 'released_by' => $actor->id, 'released_at' => now(),
                'withdrawn_at' => null, 'withdrawn_by' => null, 'withdraw_reason' => null,
            ];
            $release = $again ? tap($release)->update($values) : ResultRelease::create(['level_term_id' => $term->id, 'section_id' => $section->id] + $values);
            $term->update(['results_released' => true, 'updated_by' => $actor->id]);

            AuditService::log($actor, 'results.released', ResultRelease::class, $release->id, null, [
                'level_term_id' => $term->id,
                'section_id' => $section->id,
                'results' => ResultSnapshot::where('level_term_id', $term->id)->whereIn('subject_id', fn ($q) => $q->select('id')->from('subjects')->where('section_id', $section->id))->count(),
                'again' => $again,
            ]);

            return $release;
        });
    }
}
