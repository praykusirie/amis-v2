<?php

use App\Modules\Core\Services\AuditService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * For databases that already have roles (the seeder only sets up new ones): adds the window permission to the leaders, and gives the
 * Head of Primary the exam review permission unless someone has already changed that role on the Roles screen. On a new database there
 * are no roles yet, so nothing is granted here and the seeder does it.
 */
return new class extends Migration
{
    private const WINDOW_ROLES = ['super_admin', 'admin', 'head_of_primary', 'head_of_secondary', 'deputy_lower_secondary', 'deputy_upper_secondary'];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $windows = Permission::findOrCreate('examinations.windows.manage', 'web');
        if ($windows->wasRecentlyCreated) {
            Role::with('permissions')->whereIn('name', self::WINDOW_ROLES)->get()->each(fn (Role $role) => $this->grant($role, $windows->name));
        }

        $head = Role::where('name', 'head_of_primary')->first();
        $customised = $head !== null && DB::table('audit_events')->where('action', 'role.permissions_changed')->where('entity_id', (string) $head->id)->exists();
        if ($head !== null && ! $customised && Permission::where('name', 'examinations.review')->exists() && ! $head->hasPermissionTo('examinations.review')) {
            $this->grant($head, 'examinations.review');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Grants are left in place: the Roles screen is where they are taken away.
    }

    private function grant(Role $role, string $permission): void
    {
        $role->givePermissionTo($permission);
        AuditService::log(null, 'role.permission_added_by_migration', Role::class, $role->id, null, ['role' => $role->name, 'permission' => $permission]);
    }
};
