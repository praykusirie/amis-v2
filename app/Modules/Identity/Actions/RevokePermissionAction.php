<?php

namespace App\Modules\Identity\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use App\Modules\Identity\Models\UserPermissionRevoke;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

class RevokePermissionAction
{
    /**
     * Revoke a permission from $target, performed by $actor.
     * Creates a row in user_permission_revokes so the Gate::before blocks it even if the role carries it.
     * Rules:
     *  - Only super_admin/admin may revoke.
     *  - admin cannot revoke from a super_admin.
     *
     * @throws \InvalidArgumentException
     */
    public function execute(?User $actor, User $target, string $permissionName): void
    {
        $this->authorize($actor, $target);

        $permission = Permission::findByName($permissionName);

        DB::transaction(function () use ($actor, $target, $permission, $permissionName) {
            UserPermissionRevoke::firstOrCreate([
                'user_id' => $target->id,
                'permission_id' => $permission->id,
            ], [
                'revoked_by' => $actor?->id,
            ]);

            AuditService::log(
                $actor,
                'permission.revoked',
                User::class,
                $target->id,
                null,
                ['permission' => $permissionName],
            );
        });
    }

    private function authorize(?User $actor, User $target): void
    {
        if ($actor === null) {
            throw new \InvalidArgumentException('An actor is required to revoke permissions.');
        }

        $isSuperAdmin = $actor->hasRole('super_admin');
        $isAdmin = $actor->hasRole('admin');

        if (! $isSuperAdmin && ! $isAdmin) {
            throw new \InvalidArgumentException('Only super_admin or admin may revoke permissions.');
        }

        if (! $isSuperAdmin && $target->hasRole('super_admin')) {
            throw new \InvalidArgumentException('Only super_admin may modify a super_admin account.');
        }
    }
}
