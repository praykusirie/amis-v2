<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Services\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

class CloseTermAction
{
    public function execute(LevelTerm $levelTerm, User $actor): void
    {
        Gate::forUser($actor)->authorize('update', $levelTerm);

        DB::transaction(function () use ($levelTerm, $actor): void {
            $term = LevelTerm::whereKey($levelTerm->id)->lockForUpdate()->firstOrFail();
            // Closing again would end an admin's edit window.
            if ($term->status === 'closed') {
                throw new InvalidArgumentException('This term is already closed.');
            }
            $before = $term->toArray();
            $term->update([
                'status' => 'closed',
                'is_locked' => true,
                'allow_edit' => false,
                'unlock_until' => null,
                'updated_by' => $actor->id,
            ]);
            AuditService::log($actor, 'close', 'level_terms', $term->id, $before, $term->fresh()?->toArray());
        });
    }
}
