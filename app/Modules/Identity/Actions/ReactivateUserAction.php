<?php

namespace App\Modules\Identity\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ReactivateUserAction
{
    /**
     * @throws AuthorizationException
     */
    public function execute(User $actor, User $target): void
    {
        Gate::forUser($actor)->authorize('reactivate', $target);

        DB::transaction(function () use ($actor, $target) {
            $target->forceFill(['is_active' => true])->save();

            AuditService::log(
                $actor,
                'staff.reactivated',
                User::class,
                $target->id,
                ['is_active' => false],
                ['is_active' => true],
            );
        });
    }
}
