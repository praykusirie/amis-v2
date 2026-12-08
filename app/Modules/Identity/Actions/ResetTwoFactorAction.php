<?php

namespace App\Modules\Identity\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use Illuminate\Support\Facades\DB;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;

class ResetTwoFactorAction
{
    /**
     * Reset 2FA for a target user. Only super_admin may reset admin or super_admin 2FA.
     *
     * @throws \InvalidArgumentException
     */
    public function execute(User $actor, User $target): void
    {
        if (! $actor->hasRole('super_admin')) {
            throw new \InvalidArgumentException('Only super_admin may reset two-factor authentication.');
        }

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
