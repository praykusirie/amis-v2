<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
use App\Modules\Core\Models\CurrentLevelTerm;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Services\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

class OpenTermAction
{
    public function execute(LevelTerm $levelTerm, User $actor): void
    {
        Gate::forUser($actor)->authorize('reopen', $levelTerm);

        DB::transaction(function () use ($levelTerm, $actor): void {
            // Pointer before row, the same order SwitchCurrentTermAction locks them.
            $currentId = CurrentLevelTerm::where('level', $levelTerm->level)->sharedLock()->value('level_term_id');
            if ($currentId !== $levelTerm->id) {
                throw new InvalidArgumentException('Only the current term can be reopened. For a past term, open an edit window.');
            }
            $term = LevelTerm::whereKey($levelTerm->id)->lockForUpdate()->firstOrFail();
            $before = $term->toArray();
            $term->update([
                'status' => 'open',
                'is_locked' => false,
                'allow_edit' => false,
                'unlock_until' => null,
                'updated_by' => $actor->id,
            ]);
            AuditService::log($actor, 'open', 'level_terms', $term->id, $before, $term->fresh()?->toArray());
        });
    }
}
