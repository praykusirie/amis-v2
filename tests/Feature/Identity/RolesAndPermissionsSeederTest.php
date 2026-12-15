<?php

namespace Tests\Feature\Identity;

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Depends;
use ReflectionClass;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class RolesAndPermissionsSeederTest extends TestCase
{
    use RefreshDatabase;

    private static bool $mutatedInPreviousTest = false;

    /** @return list<string> sorted "role|permission" pairs currently stored */
    private function pairs(): array
    {
        return DB::table('role_has_permissions as rp')
            ->join('roles as r', 'r.id', '=', 'rp.role_id')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->get(['r.name as r', 'p.name as p'])
            ->map(fn ($x) => "$x->r|$x->p")
            ->sort()->values()->all();
    }

    /** @return list<string> the pairs the seeder's own DEFAULTS table promises */
    private function expectedPairs(): array
    {
        $defaults = (new ReflectionClass(RolesAndPermissionsSeeder::class))->getConstant('DEFAULTS');
        $pairs = [];
        foreach ($defaults as $permission => $roles) {
            foreach ($roles as $role) {
                $pairs[] = "$role|$permission";
            }
        }
        sort($pairs);

        return $pairs;
    }

    private function seedAgain(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function emptyTheTables(): void
    {
        DB::table('model_has_roles')->delete();
        DB::table('model_has_permissions')->delete();
        DB::table('role_has_permissions')->delete();
        DB::table('roles')->delete();
        DB::table('permissions')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_the_run_start_seed_matches_the_defaults_table(): void
    {
        $this->assertSame($this->expectedPairs(), $this->pairs());
    }

    public function test_a_fresh_database_gets_exactly_the_defaults(): void
    {
        $this->emptyTheTables();
        $this->seedAgain();

        $this->assertSame($this->expectedPairs(), $this->pairs());
    }

    public function test_a_rerun_does_not_re_add_a_permission_removed_from_an_existing_role(): void
    {
        Role::findByName('homeroom_teacher')->revokePermissionTo('students.view');

        $this->seedAgain();

        $this->assertFalse(Role::findByName('homeroom_teacher')->hasPermissionTo('students.view'));
        $this->assertTrue(Role::findByName('admin')->hasPermissionTo('students.view'));
    }

    public function test_a_role_created_later_in_a_run_that_also_creates_new_permissions(): void
    {
        // Simulate an older database: no accountant role and no students.view permission yet.
        $accountant = Role::findByName('accountant');
        DB::table('role_has_permissions')->where('role_id', $accountant->id)->delete();
        $accountant->delete();
        $students = Permission::findByName('students.view');
        DB::table('role_has_permissions')->where('permission_id', $students->id)->delete();
        $students->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->seedAgain();

        // The new role gets its full defaults, including the new permission, exactly once.
        $this->assertTrue(Role::findByName('accountant')->hasPermissionTo('students.view'));
        // Existing default roles get the new permission.
        $this->assertTrue(Role::findByName('homeroom_teacher')->hasPermissionTo('students.view'));
        $this->assertTrue(Role::findByName('admin')->hasPermissionTo('students.view'));
        $this->assertSame($this->expectedPairs(), $this->pairs());
    }

    public function test_leak_a_changes_made_inside_a_test(): void
    {
        Role::findByName('homeroom_teacher')->revokePermissionTo('students.view');
        Role::create(['name' => 'leak_probe_role']);
        Permission::create(['name' => 'leak.probe']);
        Role::findByName('admin')->givePermissionTo('leak.probe');

        $this->assertNotSame($this->expectedPairs(), $this->pairs());
        self::$mutatedInPreviousTest = true;
    }

    #[Depends('test_leak_a_changes_made_inside_a_test')]
    public function test_leak_b_the_next_test_sees_the_baseline(): void
    {
        $this->assertTrue(self::$mutatedInPreviousTest, 'The mutating test must have run first in this process.');
        $this->assertFalse(Role::where('name', 'leak_probe_role')->exists());
        $this->assertFalse(Permission::where('name', 'leak.probe')->exists());
        $this->assertSame($this->expectedPairs(), $this->pairs());
    }
}
