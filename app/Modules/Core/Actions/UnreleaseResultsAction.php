<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Services\AuditService;
use Illuminate\Support\Facades\Gate;

class UnreleaseResultsAction
{
    public function execute(LevelTerm $levelTerm, User $actor): void
    {
        Gate::forUser($actor)->authorize('update', $levelTerm);

        $before = $levelTerm->toArray();

        $levelTerm->update([
            'results_released' => false,
            'updated_by' => $actor->id,
        ]);

        AuditService::log($actor, 'unrelease_results', 'level_terms', $levelTerm->id, $before, $levelTerm->fresh()->toArray());
    }
}
