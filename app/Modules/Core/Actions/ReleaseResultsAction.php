<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Services\AuditService;
use InvalidArgumentException;

class ReleaseResultsAction
{
    public function execute(LevelTerm $levelTerm, User $actor): void
    {
        if ($levelTerm->status !== 'closed') {
            throw new InvalidArgumentException('Results can only be released for a closed term.');
        }

        $before = $levelTerm->toArray();

        $levelTerm->update([
            'results_released' => true,
            'updated_by' => $actor->id,
        ]);

        AuditService::log($actor, 'release_results', 'level_terms', $levelTerm->id, $before, $levelTerm->fresh()->toArray());
    }
}
