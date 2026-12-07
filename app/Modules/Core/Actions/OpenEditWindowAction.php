<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Services\AuditService;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

class OpenEditWindowAction
{
    private const MIN_MINUTES = 1;

    private const MAX_MINUTES = 4320; // 3 days

    public function execute(LevelTerm $levelTerm, int $minutes, User $actor): void
    {
        Gate::forUser($actor)->authorize('update', $levelTerm);

        if ($minutes < self::MIN_MINUTES || $minutes > self::MAX_MINUTES) {
            throw new InvalidArgumentException(
                sprintf('Edit window must be between %d and %d minutes.', self::MIN_MINUTES, self::MAX_MINUTES)
            );
        }

        $before = $levelTerm->toArray();

        $levelTerm->update([
            'allow_edit' => true,
            'unlock_until' => now()->addMinutes($minutes),
            'updated_by' => $actor->id,
        ]);

        AuditService::log($actor, 'open_edit_window', 'level_terms', $levelTerm->id, $before, $levelTerm->fresh()->toArray());
    }
}
