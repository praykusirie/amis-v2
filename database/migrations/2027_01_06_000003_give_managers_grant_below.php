<?php

use App\Modules\Core\Services\AuditService;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Delegated roles: heads and deputies (and admin) may give or take away extra permissions for staff below them in their own sections
 * ("staff.permissions.grant_below"). The seeder gives it to a NEW database; this creates the permission on one that already has
 * roles and gives it to the five roles only where it is missing, with one audit row per role. Nothing else about any role changes, and
 * a role the owner has customised keeps everything it has. On a database with no roles yet this does nothing.
 */
return new class extends Migration
{
    private const ROLES = ['admin', 'head_of_primary', 'head_of_secondary', 'deputy_lower_secondary', 'deputy_upper_secondary'];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $roles = Role::whereIn('name', self::ROLES)->get();

        if ($roles->isEmpty()) {
            return;
        }

        $permission = Permission::firstOrCreate(['name' => 'staff.permissions.grant_below', 'guard_name' => 'web']);

        foreach ($roles as $role) {
            if ($role->hasPermissionTo($permission)) {
                continue;
            }

            $role->givePermissionTo($permission);
            AuditService::log(null, 'role.permission_added_by_migration', Role::class, $role->id, null, ['role' => $role->name, 'permission' => $permission->name]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // The grant is left in place: the Roles screen is where it is taken away.
    }
};
