<?php

namespace App\Modules\Assessment\Actions;

use App\Models\User;
use App\Modules\Assessment\Jobs\FreezeSectionResultsJob;
use App\Modules\Assessment\Models\ResultRelease;
use App\Modules\Assessment\Support\ReleaseCounts;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Services\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

/**
 * Releases one section's results of a closed level term. No completeness gate: missing marks are information only.
 * Results with no snapshot yet are frozen first by a queued job (the row is "freezing" and parents see nothing); when everything is
 * already frozen, or there is nothing to freeze, the release flips to released at once.
 */
class ReleaseSectionResultsAction
{
    public function __construct(private CompleteReleaseAction $complete) {}

    public function execute(LevelTerm $levelTerm, Section $section, User $actor): ResultRelease
    {
        Gate::forUser($actor)->authorize('release', [ResultRelease::class, $levelTerm, $section]);

        $release = DB::transaction(function () use ($levelTerm, $section, $actor): ResultRelease {
            $term = LevelTerm::whereKey($levelTerm->id)->lockForUpdate()->firstOrFail();
            if ($term->status !== 'closed') {
                throw new InvalidArgumentException('Results can only be released for a closed term.');
            }
            $release = ResultRelease::where(['level_term_id' => $term->id, 'section_id' => $section->id])->lockForUpdate()->first();
            if ($release !== null && $release->withdrawn_at === null) {
                throw new InvalidArgumentException(match ($release->status) {
                    'freezing' => 'These results are being frozen.',
                    'failed' => 'Freezing these results failed. Use Try again.',
                    default => 'These results are already released.',
                });
            }

            $pupils = ReleaseCounts::unfrozenPupils($term->id, $section->id);
            $values = [
                'status' => 'freezing', 'released_by' => $actor->id, 'released_at' => null, 'pupils_total' => $pupils, 'pupils_done' => 0,
                'snapshots_written' => 0, 'skipped_not_calculable' => 0, 'withdrawn_at' => null, 'withdrawn_by' => null, 'withdraw_reason' => null,
            ];
            $again = $release !== null;
            $release = $again ? tap($release)->update($values) : ResultRelease::create(['level_term_id' => $term->id, 'section_id' => $section->id] + $values);

            if ($pupils === 0) {
                $this->complete->execute($release->id);
            } else {
                AuditService::log($actor, 'results.release_requested', ResultRelease::class, $release->id, null, [
                    'level_term_id' => $term->id, 'section_id' => $section->id, 'pupils' => $pupils, 'again' => $again,
                ]);
            }

            return $release->refresh();
        });

        // After the commit, so the job never runs before the row is there.
        if ($release->status === 'freezing') {
            FreezeSectionResultsJob::dispatch($release->id);
        }

        return $release;
    }
}
