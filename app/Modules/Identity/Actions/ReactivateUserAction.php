<?php

namespace App\Modules\Identity\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use Illuminate\Support\Facades\DB;

class ReactivateUserAction
{
    /**
     * @throws \InvalidArgumentException
     */
    public function execute(User $actor, User $target): void
    {
        $actorIsSuperAdmin = $actor->hasRole('super_admin');
        $actorIsAdmin = $actor->hasRole('admin');

        if (! $actorIsSuperAdmin && ! $actorIsAdmin) {
            throw new \InvalidArgumentException('Only super_admin or admin may reactivate users.');
        }

        if (! $actorIsSuperAdmin && $target->hasRole('super_admin')) {
            throw new \InvalidArgumentException('Only super_admin may reactivate a super_admin account.');
        }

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
