<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Services\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class CloseEditWindowAction
{
    public function execute(LevelTerm $levelTerm, User $actor): void
    {
        Gate::forUser($actor)->authorize('manageWindow', $levelTerm);

        DB::transaction(function () use ($levelTerm, $actor): void {
            $term = LevelTerm::whereKey($levelTerm->id)->lockForUpdate()->firstOrFail();
            $before = $term->toArray();
            $term->update([
                'allow_edit' => false,
                'unlock_until' => null,
                'updated_by' => $actor->id,
            ]);
            AuditService::log($actor, 'close_edit_window', 'level_terms', $term->id, $before, $term->fresh()?->toArray());
        });
    }
}
