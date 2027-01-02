<?php

namespace App\Modules\Identity\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use App\Modules\Identity\Models\RoleSetting;
use App\Modules\Identity\Support\RoleRuleViolation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class DeleteRoleAction
{
    /**
     * Delete a custom role nobody holds. The holders are counted again inside the transaction, with the role row locked, and
     * giving a role locks the same row (AssignRoleAction), so a person cannot be given the role while it is being deleted.
     *
     * @throws RoleRuleViolation
     * @throws AuthorizationException
     */
    public function execute(User $actor, string $roleName, string $reason): void
    {
        DB::transaction(function () use ($actor, $roleName, $reason) {
            $role = Role::where('name', $roleName)->lockForUpdate()->firstOrFail();
            $setting = RoleSetting::where('role_id', $role->id)->lockForUpdate()->firstOrFail();

            if ($role->name !== $roleName || $setting->is_system) {
                throw new RoleRuleViolation('Built-in roles cannot be deleted.', 'role');
            }

            Gate::forUser($actor)->authorize('delete', $setting);

            $holders = DB::table('model_has_roles')->where('role_id', $role->id)->count();
            if ($holders > 0) {
                throw new RoleRuleViolation($holders.($holders === 1 ? ' person holds' : ' people hold').' this role. Move them first.', 'role');
            }

            $permissions = $role->permissions()->pluck('name')->all();
            $role->delete();

            AuditService::log($actor, 'role.deleted', Role::class, $role->id, [
                'role' => $roleName,
                'label' => $setting->label,
                'permissions' => $permissions,
            ], [
                'actor_roles' => $actor->getRoleNames()->all(),
                'reason' => $reason,
            ]);
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
