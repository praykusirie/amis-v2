<?php

namespace App\Modules\Assessment\Services;

use App\Models\User;
use App\Modules\Assessment\Models\SchemeComponent;
use App\Modules\Core\Models\CurrentLevelTerm;
use App\Modules\Core\Models\LevelTerm;

/**
 * Whether marks may be written now. It says nothing about who may enter which marks: that is
 * the caller's policy. A plain service on purpose, since Gate::before would let super_admin
 * through a closed term. Call it inside the transaction that writes the mark.
 */
class EntryWindow
{
    private const CUMULATIVE = 'cumulative_assessment';

    /**
     * @param  SchemeComponent|null  $component  the score's component, for the primary period rule
     *
     * @throws EntryLockedException
     */
    public function assertOpen(int $levelTermId, User $actor, ?SchemeComponent $component = null): void
    {
        $level = LevelTerm::whereKey($levelTermId)->firstOrFail()->level;
        // Shared locks, pointer first: saves run side by side, closing the term waits for them.
        $currentId = CurrentLevelTerm::where('level', $level)->sharedLock()->value('level_term_id');
        $levelTerm = LevelTerm::whereKey($levelTermId)->sharedLock()->firstOrFail();

        $current = $currentId === $levelTerm->id && $levelTerm->status === 'open';
        if (! $current && ! $levelTerm->isEditWindowOpen()) {
            throw new EntryLockedException('Marks entry is closed for this term. Ask an administrator to open an edit window.');
        }

        // A component set to "Any time" (null) has no period, and only primary has periods.
        if ($component?->opens_window === null || $levelTerm->level !== 'primary'
            || $component->loadMissing('version')->version->window_rule !== self::CUMULATIVE
            || $actor->hasRole(['super_admin', 'admin', 'head_of_primary'])) {
            return;
        }

        $periods = LevelTerm::ASSESSMENT_PERIODS;
        $opens = array_search($component->opens_window, $periods, true);
        $now = array_search($levelTerm->current_assessment, $periods, true);
        // An unset period is the first one.
        if ($opens === false || $opens > (int) $now) {
            throw new EntryLockedException('These marks are not open yet. They open when the school moves to that assessment period.');
        }
    }
}
