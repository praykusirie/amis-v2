<?php

namespace App\Modules\Identity\Actions;

use App\Models\User;
use App\Modules\Identity\Models\UserPermissionRevoke;
use Illuminate\Auth\Access\AuthorizationException;
use Spatie\Permission\Models\Permission;

class GrantPermissionAction
{
    private const SUPER_ADMIN_ONLY = ['trash.purge', 'sms.manage'];

    /**
     * Grant a direct permission to $target, performed by $actor.
     * Rules:
     *  - The actor needs permissions.user.manage and, unless super_admin, cannot edit themself.
     *  - Only super_admin may modify a super_admin, or grant a pinned permission.
     *  - Nobody may grant what they do not hold themselves (unless super_admin).
     *  - trash.purge and sms.manage can never be granted to a non-super_admin.
     *  - Granting removes any existing revoke for that permission.
     *
     * @throws \InvalidArgumentException
     * @throws AuthorizationException
     */
    public function execute(?User $actor, User $target, string $permissionName, ?string $reason = null, ?string $version = null): void
    {
        (new UserPermissionChange)->apply(
            $actor,
            $target,
            'permission.granted',
            $reason,
            $version,
            function (User $actor, User $target) use ($permissionName) {
                $this->assertRules($actor, $target, $permissionName);

                $permission = Permission::findByName($permissionName);
                $lifted = UserPermissionRevoke::where('user_id', $target->id)->where('permission_id', $permission->id)->delete();

                // Lifting the revoke of a role default is enough: no direct grant to outlive the role.
                if ($lifted && $target->getPermissionsViaRoles()->contains('name', $permissionName)) {
                    return;
                }

                $target->givePermissionTo($permission);
            },
            ['permission' => $permissionName],
        );
    }

    private function assertRules(User $actor, User $target, string $permissionName): void
    {
        $isSuperAdmin = $actor->hasRole('super_admin');

        if ($target->getRoleNames()->all() === ['parent']) {
            throw new \InvalidArgumentException('Parent accounts cannot be given permissions.');
        }

        // Never to a non-super_admin, whoever asks.
        if (in_array($permissionName, self::SUPER_ADMIN_ONLY, true) && ! $target->hasRole('super_admin')) {
            throw new \InvalidArgumentException("'{$permissionName}' may only be held by super_admin.");
        }

        if (! $isSuperAdmin && in_array($permissionName, config('permissions_catalog.pinned'), true)) {
            throw new \InvalidArgumentException("Only super_admin may grant '{$permissionName}'.");
        }

        if (! $actor->hasAnyRole(['super_admin', 'admin']) && in_array($permissionName, config('permissions_catalog.sensitive'), true)) {
            throw new \InvalidArgumentException("Only an admin may grant '{$permissionName}'.");
        }

        if (! $isSuperAdmin && ! $actor->can($permissionName)) {
            throw new \InvalidArgumentException("You cannot grant a permission you do not hold: '{$permissionName}'.");
        }
    }
}
