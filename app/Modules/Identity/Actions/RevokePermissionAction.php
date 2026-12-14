<?php

namespace App\Modules\Identity\Actions;

use App\Models\User;
use App\Modules\Identity\Models\UserPermissionRevoke;
use Illuminate\Auth\Access\AuthorizationException;
use Spatie\Permission\Models\Permission;

class RevokePermissionAction
{
    /**
     * Revoke a permission from $target. The revoke row beats both the role default and a direct grant.
     * super_admin accounts bypass every check, so they cannot be restricted this way.
     *
     * @throws \InvalidArgumentException
     * @throws AuthorizationException
     */
    public function execute(?User $actor, User $target, string $permissionName, ?string $reason = null, ?string $version = null): void
    {
        (new UserPermissionChange)->apply(
            $actor,
            $target,
            'permission.revoked',
            $reason,
            $version,
            function (User $actor, User $target) use ($permissionName) {
                if ($target->hasRole('super_admin')) {
                    throw new \InvalidArgumentException('Permissions cannot be revoked from a super_admin.');
                }

                UserPermissionChange::assertNotReserved($actor, [$permissionName]);

                UserPermissionRevoke::firstOrCreate(
                    ['user_id' => $target->id, 'permission_id' => Permission::findByName($permissionName)->id],
                    ['revoked_by' => $actor->id],
                );
            },
            ['permission' => $permissionName],
        );
    }
}
