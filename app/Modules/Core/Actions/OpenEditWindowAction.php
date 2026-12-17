<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
use App\Modules\Core\Models\CurrentLevelTerm;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Services\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

class OpenEditWindowAction
{
    private const MIN_MINUTES = 1;

    private const MAX_MINUTES = 4320; // 3 days

    public function execute(LevelTerm $levelTerm, int $minutes, User $actor): void
    {
        Gate::forUser($actor)->authorize('manageWindow', $levelTerm);

        if ($minutes < self::MIN_MINUTES || $minutes > self::MAX_MINUTES) {
            throw new InvalidArgumentException(
                sprintf('Edit window must be between %d and %d minutes.', self::MIN_MINUTES, self::MAX_MINUTES)
            );
        }

        DB::transaction(function () use ($levelTerm, $minutes, $actor): void {
            $current = CurrentLevelTerm::where('level', $levelTerm->level)->sharedLock()->first()?->load('levelTerm.term.academicYear')->levelTerm;
            $target = LevelTerm::with('term.academicYear')->findOrFail($levelTerm->id);
            if (! $current || $target->term->calendarKey($target->term->academicYear) > $current->term->calendarKey($current->term->academicYear)) {
                throw new InvalidArgumentException('A window can be opened only on the current term or an earlier one.');
            }
            $term = LevelTerm::whereKey($levelTerm->id)->lockForUpdate()->firstOrFail();
            if ($term->status !== 'closed') {
                throw new InvalidArgumentException('This term is open. A window is for a closed term.');
            }
            $before = $term->toArray();
            $term->update([
                'allow_edit' => true,
                // Whole seconds, so the stored end is exactly the end that is enforced.
                'unlock_until' => now()->startOfSecond()->addMinutes($minutes),
                'updated_by' => $actor->id,
            ]);
            AuditService::log($actor, 'open_edit_window', 'level_terms', $term->id, $before, $term->fresh()?->toArray());
        });
    }
}
