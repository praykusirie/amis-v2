<?php

namespace App\Modules\Identity\Actions;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

class ResetUserPermissionsAction
{
    /**
     * Back to role defaults: drops every direct grant and every revoke. Roles and sections stay.
     *
     * @throws \InvalidArgumentException
     * @throws AuthorizationException
     */
    public function execute(User $actor, User $target, string $reason, ?string $version = null): void
    {
        (new UserPermissionChange)->apply(
            $actor,
            $target,
            'permission.reset_to_defaults',
            $reason,
            $version,
            function (User $actor, User $target) {
                $this->assertMayReset($actor, $target);
                $target->permissionRevokes()->delete();
                $target->syncPermissions([]);
            },
        );
    }

    /** Reset takes direct grants away and gives revoked permissions back: both sides are checked. */
    private function assertMayReset(User $actor, User $target): void
    {
        $revoked = $target->permissionRevokes()
            ->join('permissions', 'permissions.id', '=', 'user_permission_revokes.permission_id')
            ->pluck('permissions.name');

        UserPermissionChange::assertNotReserved($actor, $revoked->concat($target->permissions()->pluck('name')));

        foreach ($revoked as $permission) {
            if (! $actor->hasRole('super_admin') && ! $actor->can($permission)) {
                throw new \InvalidArgumentException("Only someone who may grant '{$permission}' can reset it.");
            }
        }
    }
}
