<?php

namespace App\Modules\Identity\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Support\Facades\Password;

class ResendSetPasswordAction
{
    /**
     * @throws \InvalidArgumentException
     */
    public function execute(User $actor, User $target): void
    {
        $actorIsSuperAdmin = $actor->hasRole('super_admin');
        $actorIsAdmin = $actor->hasRole('admin');

        if (! $actorIsSuperAdmin && ! $actorIsAdmin) {
            throw new \InvalidArgumentException('Only super_admin or admin may resend set-password links.');
        }

        if (! $actorIsSuperAdmin && $target->hasRole('super_admin')) {
            throw new \InvalidArgumentException('Only super_admin may resend a set-password link to a super_admin.');
        }

        /** @var PasswordBroker $broker */
        $broker = Password::broker('users');
        $token = $broker->createToken($target);

        $target->notify(new ResetPassword($token));

        AuditService::log(
            $actor,
            'staff.set_password_resent',
            User::class,
            $target->id,
            null,
            null,
        );
    }
}
