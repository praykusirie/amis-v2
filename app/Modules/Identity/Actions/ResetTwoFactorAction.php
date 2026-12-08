<?php

namespace App\Modules\Identity\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;

class ResetTwoFactorAction
{
    /**
     * @throws AuthorizationException
     */
    public function execute(User $actor, User $target): void
    {
        Gate::forUser($actor)->authorize('resetTwoFactor', $target);

        DB::transaction(function () use ($actor, $target) {
            app(DisableTwoFactorAuthentication::class)($target);

            AuditService::log(
                $actor,
                'staff.two_factor_reset',
                User::class,
                $target->id,
                ['two_factor_confirmed' => $target->hasEnabledTwoFactorAuthentication()],
                ['two_factor_confirmed' => false],
            );
        });
    }
}
