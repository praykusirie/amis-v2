<?php

namespace Tests\Unit\Identity;

use App\Models\User;
use App\Modules\Identity\Models\UserPermissionRevoke;
use App\Modules\Identity\Services\EffectivePermissionService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class EffectivePermissionServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_gf1_role_defaults_only_homeroom_teacher(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('homeroom_teacher');

        $service = app(EffectivePermissionService::class);
        $expected = Role::findByName('homeroom_teacher')->permissions->pluck('name')->sort()->values()->all();
        $actual = collect($service->effectiveAbilities($user))->sort()->values()->all();

        $this->assertSame($expected, $actual);

        $matrix = $service->describeForUser($user);
        $this->assertSame('role_default', $matrix['results.save']);
        $this->assertSame('none', $matrix['students.delete']);
    }

    public function test_gf2_role_defaults_plus_extra_grant(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('homeroom_teacher');
        $user->givePermissionTo('students.delete');

        $service = app(EffectivePermissionService::class);

        $this->assertContains('students.delete', $service->effectiveAbilities($user));
        $this->assertTrue($service->allows($user, 'students.delete'));
        $this->assertSame('extra_grant', $service->describeForUser($user)['students.delete']);
    }

    public function test_gf3_role_defaults_plus_revoke(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('homeroom_teacher');

        $perm = Permission::findByName('results.save');
        UserPermissionRevoke::create([
            'user_id' => $user->id,
            'permission_id' => $perm->id,
            'revoked_by' => null,
        ]);

        $service = app(EffectivePermissionService::class);

        $this->assertNotContains('results.save', $service->effectiveAbilities($user));
        $this->assertFalse($service->allows($user, 'results.save'));
        $this->assertSame('revoked', $service->describeForUser($user)['results.save']);
    }

    public function test_gf4_grant_plus_revoke_conflict_revoke_wins(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('homeroom_teacher');
        $user->givePermissionTo('students.delete');

        $perm = Permission::findByName('students.delete');
        UserPermissionRevoke::create([
            'user_id' => $user->id,
            'permission_id' => $perm->id,
            'revoked_by' => null,
        ]);

        $service = app(EffectivePermissionService::class);

        $this->assertNotContains('students.delete', $service->effectiveAbilities($user));
        $this->assertFalse($service->allows($user, 'students.delete'));
        $this->assertSame('revoked', $service->describeForUser($user)['students.delete']);
    }

    public function test_gf5_active_super_admin_has_all_and_deactivated_users_fail_gate(): void
    {
        $activeSuper = User::factory()->create(['is_active' => true]);
        $activeSuper->assignRole('super_admin');

        $inactiveSuper = User::factory()->create(['is_active' => false]);
        $inactiveSuper->assignRole('super_admin');

        $inactiveTeacher = User::factory()->create(['is_active' => false]);
        $inactiveTeacher->assignRole('homeroom_teacher');

        $service = app(EffectivePermissionService::class);

        $allPerms = Permission::pluck('name')->sort()->values()->all();
        $this->assertSame($allPerms, collect($service->effectiveAbilities($activeSuper))->sort()->values()->all());
        $this->assertTrue($service->allows($activeSuper, 'trash.purge'));

        // Deactivated users get empty abilities while keeping DB rows intact
        $this->assertSame([], $service->effectiveAbilities($inactiveSuper));
        $this->assertFalse($service->allows($inactiveSuper, 'trash.purge'));
        $this->assertTrue($inactiveSuper->hasRole('super_admin'));

        $this->assertSame([], $service->effectiveAbilities($inactiveTeacher));
        $this->assertFalse($service->allows($inactiveTeacher, 'results.save'));
        $this->assertTrue($inactiveTeacher->hasRole('homeroom_teacher'));
    }
}
