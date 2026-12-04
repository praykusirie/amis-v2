<?php

namespace App\Modules\Identity\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use App\Modules\Identity\Models\UserPermissionRevoke;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

class GrantPermissionAction
{
    private const SUPER_ADMIN_ONLY = ['trash.purge', 'sms.manage'];

    /**
     * Grant a direct permission to $target, performed by $actor.
     * Rules:
     *  - Only super_admin/admin may grant.
     *  - admin cannot grant to a super_admin.
     *  - Nobody may grant what they do not hold themselves (unless super_admin).
     *  - trash.purge and sms.manage can never be granted to a non-super_admin.
     *  - Granting removes any existing revoke for that permission.
     *
     * @throws \InvalidArgumentException
     */
    public function execute(?User $actor, User $target, string $permissionName): void
    {
        $this->authorize($actor, $target, $permissionName);

        $permission = Permission::findByName($permissionName);

        DB::transaction(function () use ($actor, $target, $permission, $permissionName) {
            // Remove any existing revoke so the grant takes effect.
            UserPermissionRevoke::where('user_id', $target->id)
                ->where('permission_id', $permission->id)
                ->delete();

            $target->givePermissionTo($permission);

            AuditService::log(
                $actor,
                'permission.granted',
                User::class,
                $target->id,
                null,
                ['permission' => $permissionName],
            );
        });
    }

    private function authorize(?User $actor, User $target, string $permissionName): void
    {
        if ($actor === null) {
            throw new \InvalidArgumentException('An actor is required to grant permissions.');
        }

        $isSuperAdmin = $actor->hasRole('super_admin');
        $isAdmin = $actor->hasRole('admin');

        if (! $isSuperAdmin && ! $isAdmin) {
            throw new \InvalidArgumentException('Only super_admin or admin may grant permissions.');
        }

        if (! $isSuperAdmin && $target->hasRole('super_admin')) {
            throw new \InvalidArgumentException('Only super_admin may modify a super_admin account.');
        }

        // super_admin-only permissions may never be granted to a non-super_admin user, even by super_admin.
        if (in_array($permissionName, self::SUPER_ADMIN_ONLY, true) && ! $target->hasRole('super_admin')) {
            throw new \InvalidArgumentException(
                "'{$permissionName}' may only be held by super_admin."
            );
        }

        // Nobody grants what they don't hold themselves (super_admin exempted by role bypass above).
        // Use can() so the actor's own revokes are respected.
        if (! $isSuperAdmin && ! $actor->can($permissionName)) {
            throw new \InvalidArgumentException(
                "You cannot grant a permission you do not hold: '{$permissionName}'."
            );
        }
    }
}
