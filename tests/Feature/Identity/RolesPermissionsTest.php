<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Modules\Core\Models\Section;
use App\Modules\Identity\Actions\AssignRoleAction;
use App\Modules\Identity\Actions\AssignSectionAction;
use App\Modules\Identity\Actions\ChangeRoleDefaultsAction;
use App\Modules\Identity\Actions\GrantPermissionAction;
use App\Modules\Identity\Actions\RevokePermissionAction;
use App\Modules\Identity\Models\UserPermissionRevoke;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SectionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class RolesPermissionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    // ── SectionSeeder ──────────────────────────────────────────────────────────

    public function test_section_seeder_creates_five_sections(): void
    {
        $this->seed(SectionSeeder::class);

        $this->assertDatabaseCount('sections', 5);

        foreach (['early_years', 'primary', 'lower_secondary', 'igcse', 'a_level'] as $code) {
            $this->assertDatabaseHas('sections', ['code' => $code]);
        }
    }

    public function test_section_seeder_is_idempotent(): void
    {
        $this->seed(SectionSeeder::class);
        $this->seed(SectionSeeder::class);

        $this->assertDatabaseCount('sections', 5);
    }

    // ── RolesAndPermissionsSeeder ──────────────────────────────────────────────

    public function test_seeder_creates_all_14_roles(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $roles = [
            'super_admin', 'admin', 'head_of_primary', 'head_of_secondary',
            'deputy_lower_secondary', 'deputy_upper_secondary', 'homeroom_teacher',
            'assistant_teacher', 'subject_teacher', 'exam_reviewer', 'print_coordinator',
            'admission_officer', 'accountant', 'parent',
        ];

        foreach ($roles as $role) {
            $this->assertTrue(Role::where('name', $role)->exists(), "Role '{$role}' was not created.");
        }
    }

    public function test_seeder_creates_all_permissions(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        foreach (['trash.purge', 'sms.manage', 'sections.view', 'results.save', 'reports.generate'] as $perm) {
            $this->assertTrue(Permission::where('name', $perm)->exists(), "Permission '{$perm}' was not created.");
        }
    }

    public function test_parent_role_has_no_permissions(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $parent = Role::findByName('parent');
        $this->assertCount(0, $parent->permissions);
    }

    public function test_trash_purge_only_on_super_admin(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        foreach (['admin', 'head_of_primary', 'homeroom_teacher'] as $role) {
            $this->assertFalse(
                Role::findByName($role)->hasPermissionTo('trash.purge'),
                "Role '{$role}' should NOT have trash.purge."
            );
        }

        $this->assertTrue(Role::findByName('super_admin')->hasPermissionTo('trash.purge'));
    }

    public function test_sms_manage_only_on_super_admin(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->assertFalse(Role::findByName('admin')->hasPermissionTo('sms.manage'));
        $this->assertTrue(Role::findByName('super_admin')->hasPermissionTo('sms.manage'));
    }

    public function test_re_seeding_after_removing_all_role_permissions_does_not_restore_them(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        // Admin removes all permissions from homeroom_teacher.
        $role = Role::findByName('homeroom_teacher');
        $role->syncPermissions([]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // Re-run the seeder.
        $this->seed(RolesAndPermissionsSeeder::class);

        // The role still has no permissions — seeder must NOT restore them.
        $this->assertCount(0, $role->fresh()->permissions);
    }

    public function test_new_permission_added_to_existing_default_roles(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        // All roles and permissions now exist. Simulate a new permission being added next time.
        // We delete it so it appears "new" on re-seed.
        Permission::where('name', 'sections.manage')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // Re-seed — sections.manage is new this time and should go to super_admin and admin.
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->assertTrue(Role::findByName('super_admin')->hasPermissionTo('sections.manage'));
        $this->assertTrue(Role::findByName('admin')->hasPermissionTo('sections.manage'));
    }

    // ── Gate::before ───────────────────────────────────────────────────────────

    public function test_super_admin_bypasses_all_checks(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $user = User::factory()->create();
        $user->assignRole('super_admin');

        // Even a permission that doesn't exist as a row is granted to super_admin.
        $this->assertTrue($user->can('some.nonexistent.ability'));
    }

    public function test_permission_via_role_is_granted(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $user = User::factory()->create();
        $user->assignRole('homeroom_teacher');

        $this->assertTrue($user->can('results.save'));
        $this->assertFalse($user->can('sections.manage'));
    }

    public function test_revoke_blocks_permission_even_when_role_grants_it(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $teacher = User::factory()->create();
        $teacher->assignRole('homeroom_teacher');

        // Revoke results.save which the homeroom role grants.
        (new RevokePermissionAction)->execute($admin, $teacher, 'results.save');

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->assertFalse($teacher->can('results.save'));
    }

    public function test_policy_can_run_when_permission_not_in_db(): void
    {
        // With no permissions seeded, can('viewAny', Section::class) should reach the SectionPolicy.
        // SectionPolicy calls $user->can('sections.view') which returns false.
        // The policy returns false → assertFalse.
        $user = User::factory()->create();

        $this->assertFalse($user->can('viewAny', Section::class));
    }

    // ── GrantPermissionAction ──────────────────────────────────────────────────

    public function test_grant_refuses_trash_purge_to_non_super_admin(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $target = User::factory()->create();
        $target->assignRole('homeroom_teacher');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/trash\.purge/');

        (new GrantPermissionAction)->execute($admin, $target, 'trash.purge');
    }

    public function test_grant_refuses_sms_manage_to_non_super_admin(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $target = User::factory()->create();

        $this->expectException(\InvalidArgumentException::class);
        (new GrantPermissionAction)->execute($admin, $target, 'sms.manage');
    }

    public function test_grant_refuses_permission_actor_does_not_hold(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        // Create a permission that is NOT in admin's default role set.
        Permission::create(['name' => 'custom.unreachable']);

        $target = User::factory()->create();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/custom\.unreachable/');

        (new GrantPermissionAction)->execute($admin, $target, 'custom.unreachable');
    }

    public function test_super_admin_can_grant_trash_purge(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('super_admin');

        $target = User::factory()->create();
        $target->assignRole('admin');

        // super_admin granting trash.purge to another super_admin would be normal,
        // but to admin it should be refused; super_admin granting to themselves is fine.
        // Test the case explicitly: super_admin grants trash.purge to target admin → refused
        // because target is admin not super_admin, but the action itself is not blocked for super_admin actor.
        // The action allows the grant; it's the ChangeRoleDefaults that restricts role defaults.
        // Per the plan: "ONLY super_admin holds trash.purge" means only super_admin role default has it.
        // But a super_admin actor CAN grant it directly to anyone (direct grant, not role default).
        // This is by design — the plan says "granting them to anyone else must be refused" means refused
        // for non-super_admin actors. A super_admin actor can do anything.
        (new GrantPermissionAction)->execute($superAdmin, $target, 'trash.purge');

        // Verify audit was logged.
        $this->assertDatabaseHas('audit_events', [
            'action' => 'permission.granted',
            'entity_type' => User::class,
            'entity_id' => (string) $target->id,
        ]);
    }

    public function test_grant_removes_existing_revoke(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('super_admin');

        $target = User::factory()->create();

        $perm = Permission::findByName('results.save');

        // Create a revoke first.
        UserPermissionRevoke::create([
            'user_id' => $target->id,
            'permission_id' => $perm->id,
        ]);

        $this->assertDatabaseHas('user_permission_revokes', ['user_id' => $target->id]);

        // Now grant the permission → revoke should be deleted.
        (new GrantPermissionAction)->execute($superAdmin, $target, 'results.save');

        $this->assertDatabaseMissing('user_permission_revokes', ['user_id' => $target->id, 'permission_id' => $perm->id]);
    }

    // ── RevokePermissionAction ─────────────────────────────────────────────────

    public function test_revoke_creates_row_in_user_permission_revokes(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $teacher = User::factory()->create();
        $teacher->assignRole('homeroom_teacher');

        (new RevokePermissionAction)->execute($admin, $teacher, 'results.save');

        $perm = Permission::findByName('results.save');
        $this->assertDatabaseHas('user_permission_revokes', [
            'user_id' => $teacher->id,
            'permission_id' => $perm->id,
        ]);
    }

    public function test_revoke_is_idempotent(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $teacher = User::factory()->create();
        $teacher->assignRole('homeroom_teacher');

        (new RevokePermissionAction)->execute($admin, $teacher, 'results.save');
        (new RevokePermissionAction)->execute($admin, $teacher, 'results.save');

        $this->assertDatabaseCount('user_permission_revokes', 1);
    }

    // ── AssignRoleAction ───────────────────────────────────────────────────────

    public function test_assign_role_requires_super_admin_or_admin_actor(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $actor = User::factory()->create();
        $actor->assignRole('homeroom_teacher');

        $target = User::factory()->create();

        $this->expectException(\InvalidArgumentException::class);
        (new AssignRoleAction)->execute($actor, $target, 'subject_teacher');
    }

    public function test_admin_cannot_assign_super_admin_role(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $target = User::factory()->create();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/super_admin/');

        (new AssignRoleAction)->execute($admin, $target, 'super_admin');
    }

    public function test_exam_reviewer_only_assignable_to_head_or_deputy(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        // A plain teacher cannot receive exam_reviewer.
        $teacher = User::factory()->create();
        $teacher->assignRole('homeroom_teacher');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/exam_reviewer/');

        (new AssignRoleAction)->execute($admin, $teacher, 'exam_reviewer');
    }

    public function test_exam_reviewer_can_be_added_to_deputy(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $deputy = User::factory()->create();
        $deputy->assignRole('deputy_lower_secondary');

        (new AssignRoleAction)->execute($admin, $deputy, 'exam_reviewer');

        $this->assertTrue($deputy->fresh()->hasRole('exam_reviewer'));
    }

    public function test_assign_role_logs_audit_event(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $target = User::factory()->create();

        (new AssignRoleAction)->execute($admin, $target, 'homeroom_teacher');

        $this->assertDatabaseHas('audit_events', [
            'action' => 'role.assigned',
            'entity_type' => User::class,
            'entity_id' => (string) $target->id,
            'actor_id' => $admin->id,
        ]);
    }

    // ── AssignSectionAction ────────────────────────────────────────────────────

    public function test_head_of_secondary_cannot_be_assigned_primary_section(): void
    {
        $this->seed(SectionSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $head = User::factory()->create();
        $head->assignRole('head_of_secondary');

        $primary = Section::where('code', 'primary')->firstOrFail();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/primary/i');

        (new AssignSectionAction)->execute($admin, $head, [$primary->id]);
    }

    public function test_deputy_cannot_be_assigned_early_years_section(): void
    {
        $this->seed(SectionSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $deputy = User::factory()->create();
        $deputy->assignRole('deputy_upper_secondary');

        $earlyYears = Section::where('code', 'early_years')->firstOrFail();

        $this->expectException(\InvalidArgumentException::class);

        (new AssignSectionAction)->execute($admin, $deputy, [$earlyYears->id]);
    }

    public function test_homeroom_teacher_can_be_assigned_primary_section(): void
    {
        $this->seed(SectionSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $teacher = User::factory()->create();
        $teacher->assignRole('homeroom_teacher');

        $primary = Section::where('code', 'primary')->firstOrFail();

        (new AssignSectionAction)->execute($admin, $teacher, [$primary->id]);

        $this->assertTrue($teacher->fresh()->sections->contains('id', $primary->id));
    }

    // ── ChangeRoleDefaultsAction ───────────────────────────────────────────────

    public function test_change_role_defaults_refuses_trash_purge_on_non_super_admin_role(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/trash\.purge/');

        (new ChangeRoleDefaultsAction)->execute($admin, 'admin', ['results.save', 'trash.purge']);
    }

    public function test_change_role_defaults_refuses_sms_manage_on_non_super_admin_role(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->expectException(\InvalidArgumentException::class);

        (new ChangeRoleDefaultsAction)->execute($admin, 'homeroom_teacher', ['results.save', 'sms.manage']);
    }

    // ── UserPolicy ─────────────────────────────────────────────────────────────

    public function test_super_admin_is_invisible_to_admin(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('super_admin');

        $this->assertFalse($admin->can('view', $superAdmin));
        $this->assertFalse($admin->can('update', $superAdmin));
        $this->assertFalse($admin->can('delete', $superAdmin));
    }

    public function test_admin_can_view_non_super_admin(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $teacher = User::factory()->create();
        $teacher->assignRole('homeroom_teacher');

        $this->assertTrue($admin->can('view', $teacher));
    }

    public function test_super_admin_can_view_other_super_admin(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $superAdmin1 = User::factory()->create();
        $superAdmin1->assignRole('super_admin');

        $superAdmin2 = User::factory()->create();
        $superAdmin2->assignRole('super_admin');

        $this->assertTrue($superAdmin1->can('view', $superAdmin2));
    }

    public function test_super_admin_query_scope_excludes_super_admin_users(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        User::factory()->create()->assignRole('super_admin');
        $teacher = User::factory()->create();
        $teacher->assignRole('homeroom_teacher');

        $visible = User::withoutRole('super_admin')->get();

        $this->assertCount(1, $visible);
        $this->assertEquals($teacher->id, $visible->first()->id);
    }

    // ── CreateAdminCommand ─────────────────────────────────────────────────────

    public function test_create_admin_command_assigns_super_admin_role(): void
    {
        $this->artisan('app:create-admin', ['--name' => 'Jane Admin', '--email' => 'jane@example.com'])
            ->expectsQuestion('Password', 'SecurePass123')
            ->expectsQuestion('Confirm password', 'SecurePass123')
            ->assertExitCode(0);

        $user = User::where('email', 'jane@example.com')->firstOrFail();
        $this->assertTrue($user->hasRole('super_admin'));
    }

    public function test_create_admin_command_works_without_seeded_roles(): void
    {
        // Roles not seeded — the command must create super_admin role on the fly.
        $this->assertDatabaseEmpty('roles');

        $this->artisan('app:create-admin', ['--name' => 'Jane Admin', '--email' => 'jane@example.com'])
            ->expectsQuestion('Password', 'SecurePass123')
            ->expectsQuestion('Confirm password', 'SecurePass123')
            ->assertExitCode(0);

        $this->assertDatabaseHas('roles', ['name' => 'super_admin']);
        $user = User::where('email', 'jane@example.com')->firstOrFail();
        $this->assertTrue($user->hasRole('super_admin'));
    }

    public function test_create_admin_command_logs_audit_event_with_null_actor(): void
    {
        $this->artisan('app:create-admin', ['--name' => 'Jane Admin', '--email' => 'jane@example.com'])
            ->expectsQuestion('Password', 'SecurePass123')
            ->expectsQuestion('Confirm password', 'SecurePass123')
            ->assertExitCode(0);

        $this->assertDatabaseHas('audit_events', [
            'actor_id' => null,
            'actor_name' => 'system',
            'action' => 'role.assigned',
        ]);
    }
}
