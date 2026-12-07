<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Services\AuditService;
use Illuminate\Support\Facades\Gate;

class OpenTermAction
{
    public function execute(LevelTerm $levelTerm, User $actor): void
    {
        Gate::forUser($actor)->authorize('update', $levelTerm);

        $before = $levelTerm->toArray();

        $levelTerm->update([
            'status' => 'open',
            'is_locked' => false,
            'allow_edit' => false,
            'unlock_until' => null,
            'updated_by' => $actor->id,
        ]);

        AuditService::log($actor, 'open', 'level_terms', $levelTerm->id, $before, $levelTerm->fresh()->toArray());
    }
}
