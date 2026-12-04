<?php

namespace App\Modules\Identity\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class ChangeRoleDefaultsAction
{
    private const SUPER_ADMIN_ONLY = ['trash.purge', 'sms.manage'];

    /**
     * Replace the default permission set for $roleName.
     * Rules:
     *  - Only super_admin/admin may change role defaults.
     *  - trash.purge and sms.manage can never be added as a default for any role except super_admin.
     *
     * @param  string[]  $permissionNames
     *
     * @throws \InvalidArgumentException
     */
    public function execute(?User $actor, string $roleName, array $permissionNames): void
    {
        $this->authorize($actor, $roleName, $permissionNames);

        $role = Role::findByName($roleName);
        $permissions = Permission::whereIn('name', $permissionNames)->get();

        DB::transaction(function () use ($actor, $role, $permissions, $permissionNames) {
            $before = $role->permissions->pluck('name')->toArray();

            $role->syncPermissions($permissions);

            app(PermissionRegistrar::class)->forgetCachedPermissions();

            AuditService::log(
                $actor,
                'role.permissions_changed',
                Role::class,
                $role->id,
                ['permissions' => $before],
                ['permissions' => $permissionNames],
            );
        });
    }

    /**
     * @param  string[]  $permissionNames
     *
     * @throws \InvalidArgumentException
     */
    private function authorize(?User $actor, string $roleName, array $permissionNames): void
    {
        if ($actor === null) {
            throw new \InvalidArgumentException('An actor is required to change role defaults.');
        }

        $isSuperAdmin = $actor->hasRole('super_admin');
        $isAdmin = $actor->hasRole('admin');

        if (! $isSuperAdmin && ! $isAdmin) {
            throw new \InvalidArgumentException('Only super_admin or admin may change role defaults.');
        }

        if (! $isSuperAdmin && $roleName === 'super_admin') {
            throw new \InvalidArgumentException(
                'Only super_admin may change the super_admin role defaults.'
            );
        }

        // super_admin-only permissions may never be a default on any non-super_admin role,
        // regardless of who the actor is.
        if ($roleName !== 'super_admin') {
            foreach (self::SUPER_ADMIN_ONLY as $restricted) {
                if (in_array($restricted, $permissionNames, true)) {
                    throw new \InvalidArgumentException(
                        "'{$restricted}' may only be a default for super_admin."
                    );
                }
            }
        }

        // Nobody adds a right to a role that they themselves do not hold.
        // Use can() so the actor's own revokes are respected.
        if (! $isSuperAdmin) {
            foreach ($permissionNames as $perm) {
                if (! $actor->can($perm)) {
                    throw new \InvalidArgumentException(
                        "You cannot add permission '{$perm}' to a role: you do not hold it."
                    );
                }
            }
        }
    }
}
