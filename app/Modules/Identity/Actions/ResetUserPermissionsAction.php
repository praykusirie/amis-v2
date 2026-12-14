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
                $this->assertMayRestore($actor, $target);
                $target->permissionRevokes()->delete();
                $target->syncPermissions([]);
            },
        );
    }

    /** Lifting a revoke gives the permission back, so the grant rules apply. */
    private function assertMayRestore(User $actor, User $target): void
    {
        if ($actor->hasRole('super_admin')) {
            return;
        }

        $revoked = $target->permissionRevokes()
            ->join('permissions', 'permissions.id', '=', 'user_permission_revokes.permission_id')
            ->pluck('permissions.name');

        $reserved = config('permissions_catalog.pinned');

        if (! $actor->hasRole('admin')) {
            $reserved = [...$reserved, ...config('permissions_catalog.sensitive')];
        }

        foreach ($revoked as $permission) {
            if (in_array($permission, $reserved, true) || ! $actor->can($permission)) {
                throw new \InvalidArgumentException("Only someone who may grant '{$permission}' can reset it.");
            }
        }
    }
}
