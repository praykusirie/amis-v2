<?php

use App\Modules\Core\Services\AuditService;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Delegated roles: the admin role now holds "roles.manage" (create, edit and delete custom roles, and edit the defaults of roles
 * below admin). The seeder gives it to a NEW database; this gives it to one that already has roles, only if it is missing, and
 * writes one audit row. Nothing else about any role changes. On a database with no roles yet this does nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $admin = Role::where('name', 'admin')->first();
        $permission = Permission::where('name', 'roles.manage')->first();

        if ($admin === null || $permission === null || $admin->hasPermissionTo('roles.manage')) {
            return;
        }

        $admin->givePermissionTo($permission);
        AuditService::log(null, 'role.permission_added_by_migration', Role::class, $admin->id, null, ['role' => 'admin', 'permission' => 'roles.manage']);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // The grant is left in place: the Roles screen is where it is taken away.
    }
};
