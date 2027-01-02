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
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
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

    public function test_parent_role_has_no_permissions(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->assertCount(0, Role::findByName('parent')->permissions);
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

        $role = Role::findByName('homeroom_teacher');
        $role->syncPermissions([]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->assertCount(0, $role->fresh()->permissions);
    }

    public function test_new_permission_added_to_existing_default_roles(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        Permission::where('name', 'sections.manage')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->assertTrue(Role::findByName('super_admin')->hasPermissionTo('sections.manage'));
        $this->assertTrue(Role::findByName('admin')->hasPermissionTo('sections.manage'));
    }

    // ── Full role-permissions table (written from spec, not from seeder) ────────

    /**
     * @return array<string, array{string, string[]}>
     */
    public static function rolePermissionsProvider(): array
    {
        // Sorted alphabetically within each list for deterministic comparison.
        // 3 new permissions added in task 1.2b: classes.view, year_groups.view, year_groups.manage
        // 2 new permissions added in task 1.3: staff.view, staff.manage
        // 2 new permissions added in task 1.4: students.leave.approve, students.leave.request
        // 2 new permissions added in task 1.5: guardians.manage, guardians.view
        $allPermissions = [
            'academic_years.manage', 'academic_years.view',
            'accounts.manage', 'admission.manage', 'admission.review', 'admission.view',
            'attendance.daily.manage', 'attendance.daily.view',
            'branding.manage', 'classes.manage', 'classes.view',
            'deputy.all_classes',
            'examinations.edit_copies', 'examinations.print', 'examinations.review', 'examinations.submit', 'examinations.windows.manage',
            'files.download',
            'guardians.manage', 'guardians.view',
            'homeroom.assign', 'homeroom.manage',
            'level_terms.manage', 'level_terms.view',
            'manage_student_sis_data', 'management.assign_users',
            'parents.manage', 'planning.approve', 'planning.manage', 'planning.manage_all', 'planning.view',
            'reports.approve', 'reports.generate', 'reports.templates.manage', 'reports.twm_toggle', 'result_entry_sub_windows', 'results.save',
            'rollover.manage', 'rules.manage',
            'sections.manage', 'sections.view',
            'settings.manage',
            'sms.audit.all', 'sms.center', 'sms.manage', 'sms.send',
            'staff.manage', 'staff.view',
            'stream_transfer.manage', 'students.add', 'students.delete', 'students.edit',
            'students.leave.approve', 'students.leave.request',
            'students.photo', 'students.subject_assign', 'students.subjects.manage', 'students.view',
            'subjects.assign', 'subjects.manage',
            'teaching_load.manage', 'terms.manage', 'terms.view',
            'trash.purge', 'trash.restore', 'trash.view',
            'users.edit_others', 'users.manage',
            'year_groups.manage', 'year_groups.view',
            // 3 new permissions added in task 2.2, and the delegated-roles permission
            'permissions.user.manage', 'roles.manage', 'staff.roles.assign_limited', 'staff.permissions.grant_below', 'staff.sections.assign_below',
        ];

        // admin = everything except trash.purge and sms.manage (roles.manage joined admin with delegated roles)
        $adminPermissions = array_values(array_diff($allPermissions, ['trash.purge', 'sms.manage']));

        $headsPermissions = [
            'academic_years.view',
            'accounts.manage', 'admission.manage', 'admission.review', 'admission.view',
            'attendance.daily.manage', 'attendance.daily.view',
            'branding.manage', 'classes.manage', 'classes.view',
            'examinations.windows.manage',
            'guardians.manage', 'guardians.view',
            'homeroom.assign', 'homeroom.manage',
            'level_terms.manage', 'level_terms.view',
            'manage_student_sis_data',
            'parents.manage', 'planning.approve', 'planning.manage', 'planning.manage_all', 'planning.view',
            'reports.approve', 'reports.generate', 'reports.templates.manage', 'reports.twm_toggle', 'results.save',
            'rules.manage',
            'sections.view', 'settings.manage', 'sms.send',
            'students.add', 'students.delete', 'students.edit', 'students.leave.approve',
            'students.photo', 'students.subject_assign', 'students.subjects.manage', 'students.view',
            'subjects.manage',
            'teaching_load.manage', 'terms.view',
            'trash.restore', 'trash.view',
            'users.manage',
            'year_groups.manage', 'year_groups.view',
            'staff.roles.assign_limited', 'staff.permissions.grant_below', 'staff.sections.assign_below',
        ];

        $deputiesPermissions = [
            'academic_years.view',
            'accounts.manage', 'admission.manage', 'admission.view',
            'attendance.daily.manage', 'attendance.daily.view',
            'classes.manage', 'classes.view',
            'examinations.windows.manage',
            'guardians.manage', 'guardians.view',
            'level_terms.manage', 'level_terms.view',
            'parents.manage', 'planning.approve', 'planning.manage_all', 'planning.view',
            'reports.approve', 'reports.generate', 'reports.twm_toggle', 'results.save',
            'rules.manage',
            'sections.view', 'sms.send',
            'students.add', 'students.delete', 'students.edit', 'students.leave.approve',
            'students.photo', 'students.subject_assign', 'students.subjects.manage', 'students.view',
            'subjects.manage',
            'terms.view',
            'trash.restore', 'trash.view',
            'users.manage',
            'year_groups.manage', 'year_groups.view',
            'staff.roles.assign_limited', 'staff.permissions.grant_below', 'staff.sections.assign_below',
        ];

        return [
            'super_admin' => ['super_admin', $allPermissions],
            'admin' => ['admin', $adminPermissions],
            // Head of Primary also reviews primary exam papers (owner decision 2026-12-31).
            'head_of_primary' => ['head_of_primary', [...$headsPermissions, 'examinations.review']],
            'head_of_secondary' => ['head_of_secondary', $headsPermissions],
            'deputy_lower_secondary' => ['deputy_lower_secondary', $deputiesPermissions],
            'deputy_upper_secondary' => ['deputy_upper_secondary', $deputiesPermissions],
            'homeroom_teacher' => ['homeroom_teacher', [
                'academic_years.view',
                'attendance.daily.manage', 'attendance.daily.view',
                'classes.view',
                'examinations.submit',
                'guardians.view',
                'level_terms.view',
                'planning.manage', 'planning.view',
                'reports.generate', 'results.save',
                'sections.view',
                'students.add', 'students.edit', 'students.leave.request', 'students.photo', 'students.view',
                'terms.view',
                'year_groups.view',
            ]],
            'assistant_teacher' => ['assistant_teacher', [
                'academic_years.view',
                'attendance.daily.manage', 'attendance.daily.view',
                'classes.view',
                'examinations.submit',
                'guardians.view',
                'level_terms.view',
                'reports.generate', 'results.save',
                'sections.view',
                'students.add', 'students.edit', 'students.leave.request', 'students.view',
                'terms.view',
                'year_groups.view',
            ]],
            'subject_teacher' => ['subject_teacher', [
                'academic_years.view',
                'classes.view',
                'examinations.submit',
                'level_terms.view',
                'planning.manage', 'planning.view',
                'results.save',
                'sections.view',
                'students.view',
                'terms.view',
                'year_groups.view',
            ]],
            'exam_reviewer' => ['exam_reviewer', [
                'academic_years.view',
                'classes.view',
                'examinations.review',
                'level_terms.view',
                'sections.view',
                'terms.view',
                'year_groups.view',
            ]],
            'print_coordinator' => ['print_coordinator', [
                'academic_years.view',
                'classes.view',
                'examinations.edit_copies', 'examinations.print',
                'level_terms.view',
                'sections.view',
                'terms.view',
                'year_groups.view',
            ]],
            'admission_officer' => ['admission_officer', [
                'academic_years.view',
                'admission.manage', 'admission.view',
                'attendance.daily.view',
                'classes.view',
                'guardians.manage', 'guardians.view',
                'level_terms.view',
                'parents.manage',
                'sections.view',
                'students.add', 'students.edit', 'students.photo', 'students.view',
                'terms.view',
                'year_groups.view',
            ]],
            'accountant' => ['accountant', [
                'academic_years.view',
                'accounts.manage',
                'classes.view',
                'guardians.view',
                'level_terms.view',
                'sections.view',
                'sms.send',
                'students.view',
                'terms.view',
                'year_groups.view',
            ]],
            'parent' => ['parent', []],
        ];
    }

    /**
     * Assert each role has exactly the permissions from the spec — nothing missing, nothing extra.
     *
     * @param  string[]  $expectedPermissions
     */
    #[DataProvider('rolePermissionsProvider')]
    public function test_role_has_exact_permissions(string $roleName, array $expectedPermissions): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $role = Role::findByName($roleName);
        $actual = $role->permissions->pluck('name')->sort()->values()->toArray();
        sort($expectedPermissions);

        $missing = array_values(array_diff($expectedPermissions, $actual));
        $extra = array_values(array_diff($actual, $expectedPermissions));

        $this->assertEmpty(
            $missing,
            "Role '{$roleName}' is missing permissions: ".implode(', ', $missing)
        );
        $this->assertEmpty(
            $extra,
            "Role '{$roleName}' has unexpected extra permissions: ".implode(', ', $extra)
        );
    }

    // ── Gate::before ───────────────────────────────────────────────────────────

    public function test_super_admin_bypasses_all_checks(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $user = User::factory()->create();
        $user->assignRole('super_admin');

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

        (new RevokePermissionAction)->execute($admin, $teacher, 'results.save');

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->assertFalse($teacher->can('results.save'));
    }

    public function test_policy_can_run_when_permission_not_in_db(): void
    {
        $user = User::factory()->create();

        $this->assertFalse($user->can('viewAny', Section::class));
    }

    // ── GrantPermissionAction ──────────────────────────────────────────────────

    public function test_grant_refuses_trash_purge_to_non_super_admin_user(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('super_admin');

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        // Even super_admin actor cannot grant trash.purge to a non-super_admin user.
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/trash\.purge/');

        (new GrantPermissionAction)->execute($superAdmin, $admin, 'trash.purge');
    }

    public function test_grant_refuses_sms_manage_to_non_super_admin_user(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('super_admin');

        $target = User::factory()->create();
        $target->assignRole('admin');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/sms\.manage/');

        (new GrantPermissionAction)->execute($superAdmin, $target, 'sms.manage');
    }

    public function test_grant_refuses_trash_purge_even_when_actor_is_admin(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $target = User::factory()->create();
        $target->assignRole('homeroom_teacher');

        $this->expectException(\InvalidArgumentException::class);

        (new GrantPermissionAction)->execute($admin, $target, 'trash.purge');
    }

    public function test_grant_refuses_permission_actor_does_not_hold(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        Permission::create(['name' => 'custom.unreachable']);

        $target = User::factory()->create();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/custom\.unreachable/');

        (new GrantPermissionAction)->execute($admin, $target, 'custom.unreachable');
    }

    public function test_super_admin_can_grant_trash_purge_to_another_super_admin(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('super_admin');

        $target = User::factory()->create();
        $target->assignRole('super_admin');

        // super_admin granting trash.purge to a super_admin user is fine (they already hold it).
        (new GrantPermissionAction)->execute($superAdmin, $target, 'trash.purge');

        $this->assertDatabaseHas('audit_events', [
            'action' => 'permission.granted',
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

        UserPermissionRevoke::create([
            'user_id' => $target->id,
            'permission_id' => $perm->id,
        ]);

        (new GrantPermissionAction)->execute($superAdmin, $target, 'results.save');

        $this->assertDatabaseMissing('user_permission_revokes', [
            'user_id' => $target->id,
            'permission_id' => $perm->id,
        ]);
    }

    // ── Audit rows ─────────────────────────────────────────────────────────────

    public function test_grant_permission_logs_audit_row(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $teacher = User::factory()->create();

        (new GrantPermissionAction)->execute($admin, $teacher, 'sections.view');

        $this->assertDatabaseHas('audit_events', [
            'action' => 'permission.granted',
            'entity_type' => User::class,
            'entity_id' => (string) $teacher->id,
            'actor_id' => $admin->id,
        ]);
    }

    public function test_revoke_permission_logs_audit_row(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $teacher = User::factory()->create();
        $teacher->assignRole('homeroom_teacher');

        (new RevokePermissionAction)->execute($admin, $teacher, 'results.save');

        $this->assertDatabaseHas('audit_events', [
            'action' => 'permission.revoked',
            'entity_type' => User::class,
            'entity_id' => (string) $teacher->id,
            'actor_id' => $admin->id,
        ]);
    }

    public function test_change_role_defaults_logs_audit_row(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('super_admin');

        $role = Role::findByName('homeroom_teacher');

        (new ChangeRoleDefaultsAction)->execute($superAdmin, 'homeroom_teacher', ['results.save']);

        $this->assertDatabaseHas('audit_events', [
            'action' => 'role.permissions_changed',
            'entity_type' => Role::class,
            'entity_id' => (string) $role->id,
            'actor_id' => $superAdmin->id,
        ]);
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

        $this->expectException(AuthorizationException::class);
        (new AssignRoleAction)->execute($actor, $target, 'subject_teacher');
    }

    public function test_admin_cannot_assign_super_admin_role(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $target = User::factory()->create();

        $this->expectException(AuthorizationException::class);

        (new AssignRoleAction)->execute($admin, $target, 'super_admin');
    }

    public function test_exam_reviewer_only_assignable_to_head_or_deputy(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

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

    public function test_assigning_head_of_secondary_role_refused_if_target_has_primary_section(): void
    {
        $this->seed(SectionSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $target = User::factory()->create();
        // Give target a primary section first.
        $primary = Section::where('code', 'primary')->firstOrFail();
        $target->sections()->attach($primary->id);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/primary sections/');

        (new AssignRoleAction)->execute($admin, $target, 'head_of_secondary');
    }

    public function test_assigning_deputy_role_refused_if_target_has_primary_section(): void
    {
        $this->seed(SectionSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $target = User::factory()->create();
        $earlyYears = Section::where('code', 'early_years')->firstOrFail();
        $target->sections()->attach($earlyYears->id);

        $this->expectException(\InvalidArgumentException::class);

        (new AssignRoleAction)->execute($admin, $target, 'deputy_upper_secondary');
    }

    public function test_assigning_head_of_primary_role_refused_if_target_has_secondary_section(): void
    {
        $this->seed(SectionSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $target = User::factory()->create();
        $secondary = Section::where('code', 'lower_secondary')->firstOrFail();
        $target->sections()->attach($secondary->id);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/secondary sections/');

        (new AssignRoleAction)->execute($admin, $target, 'head_of_primary');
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

    public function test_head_of_primary_cannot_be_assigned_secondary_section(): void
    {
        $this->seed(SectionSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $head = User::factory()->create();
        $head->assignRole('head_of_primary');

        $secondary = Section::where('code', 'lower_secondary')->firstOrFail();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/secondary/i');

        (new AssignSectionAction)->execute($admin, $head, [$secondary->id]);
    }

    public function test_admin_cannot_change_super_admin_sections(): void
    {
        $this->seed(SectionSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('super_admin');

        $section = Section::where('code', 'primary')->firstOrFail();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/super_admin/i');

        (new AssignSectionAction)->execute($admin, $superAdmin, [$section->id]);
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

    public function test_change_role_defaults_refuses_trash_purge_on_any_non_super_admin_role(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('super_admin');

        // Even super_admin actor cannot add trash.purge to the admin role defaults.
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/trash\.purge/');

        (new ChangeRoleDefaultsAction)->execute($superAdmin, 'admin', ['results.save', 'trash.purge']);
    }

    public function test_change_role_defaults_refuses_sms_manage_on_any_non_super_admin_role(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('super_admin');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/sms\.manage/');

        (new ChangeRoleDefaultsAction)->execute($superAdmin, 'homeroom_teacher', ['results.save', 'sms.manage']);
    }

    public function test_change_role_defaults_refuses_permission_actor_does_not_hold(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $admin->givePermissionTo('roles.manage');

        Permission::create(['name' => 'custom.unreachable']);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/custom\.unreachable/');

        (new ChangeRoleDefaultsAction)->execute($admin, 'homeroom_teacher', ['results.save', 'custom.unreachable']);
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

    // ── Permission keys that must stay super_admin/admin only ──────────────────

    public function test_deputy_all_classes_is_never_a_role_default_below_admin(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        foreach (['deputy_lower_secondary', 'deputy_upper_secondary', 'homeroom_teacher'] as $role) {
            $this->assertFalse(
                Role::findByName($role)->hasPermissionTo('deputy.all_classes'),
                "Role '{$role}' should NOT have deputy.all_classes."
            );
        }
    }

    public function test_files_download_is_never_a_role_default_below_admin(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        foreach (['head_of_primary', 'homeroom_teacher', 'subject_teacher'] as $role) {
            $this->assertFalse(
                Role::findByName($role)->hasPermissionTo('files.download'),
                "Role '{$role}' should NOT have files.download."
            );
        }
    }

    public function test_stream_transfer_manage_is_super_admin_and_admin_only(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->assertTrue(Role::findByName('super_admin')->hasPermissionTo('stream_transfer.manage'));
        $this->assertTrue(Role::findByName('admin')->hasPermissionTo('stream_transfer.manage'));
        $this->assertFalse(Role::findByName('head_of_primary')->hasPermissionTo('stream_transfer.manage'));
        $this->assertFalse(Role::findByName('head_of_secondary')->hasPermissionTo('stream_transfer.manage'));
    }

    public function test_homeroom_assign_is_on_both_heads_not_deputies(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->assertTrue(Role::findByName('head_of_primary')->hasPermissionTo('homeroom.assign'));
        $this->assertTrue(Role::findByName('head_of_secondary')->hasPermissionTo('homeroom.assign'));
        $this->assertFalse(Role::findByName('deputy_lower_secondary')->hasPermissionTo('homeroom.assign'));
    }

    public function test_trash_restore_is_on_heads_and_deputies(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        foreach (['head_of_primary', 'head_of_secondary', 'deputy_lower_secondary', 'deputy_upper_secondary'] as $role) {
            $this->assertTrue(
                Role::findByName($role)->hasPermissionTo('trash.restore'),
                "Role '{$role}' should have trash.restore."
            );
        }

        $this->assertFalse(Role::findByName('homeroom_teacher')->hasPermissionTo('trash.restore'));
    }

    // ── Revoke isolation and seeder safety ────────────────────────────────────

    public function test_revoke_affects_one_user_only(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $teacher1 = User::factory()->create();
        $teacher1->assignRole('homeroom_teacher');

        $teacher2 = User::factory()->create();
        $teacher2->assignRole('homeroom_teacher');

        (new RevokePermissionAction)->execute($admin, $teacher1, 'results.save');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->assertFalse($teacher1->can('results.save'));
        $this->assertTrue($teacher2->can('results.save'));
    }

    public function test_re_seeding_keeps_user_grants_and_revokes(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $teacher = User::factory()->create();
        $teacher->assignRole('homeroom_teacher');

        // Direct grant: sections.manage is not in homeroom_teacher defaults.
        $teacher->givePermissionTo('sections.manage');

        // Direct revoke: remove results.save via revoke table.
        (new RevokePermissionAction)->execute($admin, $teacher, 'results.save');
        $perm = Permission::findByName('results.save');

        // Re-seed.
        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // Direct grant preserved.
        $this->assertTrue($teacher->fresh()->hasDirectPermission('sections.manage'));

        // Revoke row preserved.
        $this->assertDatabaseHas('user_permission_revokes', [
            'user_id' => $teacher->id,
            'permission_id' => $perm->id,
        ]);
    }

    // ── Revoked right blocks real HTTP route ──────────────────────────────────

    public function test_revoked_right_returns_403_on_real_route(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $teacher = User::factory()->create();
        $teacher->assignRole('homeroom_teacher'); // students.view is in homeroom_teacher defaults

        // Before revoke: access is allowed.
        $this->actingAs($teacher)->get(route('students.index'))->assertOk();

        // Revoke students.view.
        (new RevokePermissionAction)->execute($admin, $teacher, 'students.view');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // After revoke: 403.
        $this->actingAs($teacher)->get(route('students.index'))->assertForbidden();
    }

    // ── Grant/change-defaults check respects actor revokes ────────────────────

    public function test_grant_check_uses_actors_own_revokes(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('super_admin');

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        // Revoke sections.manage from the admin actor.
        (new RevokePermissionAction)->execute($superAdmin, $admin, 'sections.manage');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $target = User::factory()->create();

        // Admin no longer holds sections.manage (revoked) so cannot grant it.
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/sections\.manage/');

        (new GrantPermissionAction)->execute($admin, $target, 'sections.manage');
    }

    public function test_change_role_defaults_check_uses_actors_own_revokes(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('super_admin');

        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $admin->givePermissionTo('roles.manage');

        // Revoke sections.manage from the admin actor.
        (new RevokePermissionAction)->execute($superAdmin, $admin, 'sections.manage');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // Admin no longer holds sections.manage so cannot add it to a role.
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/sections\.manage/');

        (new ChangeRoleDefaultsAction)->execute($admin, 'homeroom_teacher', ['results.save', 'sections.manage']);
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
        // The suite seeds roles once per run; this test needs the unseeded state, so remove them here (rolled back with the test).
        DB::table('role_has_permissions')->delete();
        DB::table('roles')->delete();
        DB::table('permissions')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->assertDatabaseEmpty('roles');

        $this->artisan('app:create-admin', ['--name' => 'Jane Admin', '--email' => 'jane@example.com'])
            ->expectsQuestion('Password', 'SecurePass123')
            ->expectsQuestion('Confirm password', 'SecurePass123')
            ->assertExitCode(0);

        $this->assertDatabaseHas('roles', ['name' => 'super_admin']);
        $this->assertTrue(User::where('email', 'jane@example.com')->firstOrFail()->hasRole('super_admin'));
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
