<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Services\AuditService;

class CloseTermAction
{
    public function execute(LevelTerm $levelTerm, User $actor): void
    {
        $before = $levelTerm->toArray();

        $levelTerm->update([
            'status' => 'closed',
            'is_locked' => true,
            'allow_edit' => false,
            'unlock_until' => null,
            'updated_by' => $actor->id,
        ]);

        AuditService::log($actor, 'close', 'level_terms', $levelTerm->id, $before, $levelTerm->fresh()->toArray());
    }
}
