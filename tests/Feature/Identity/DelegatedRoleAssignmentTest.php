<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\Section;
use App\Modules\Identity\Actions\AssignRoleAction;
use App\Modules\Identity\Actions\RemoveRoleAction;
use App\Modules\Identity\Models\RoleSetting;
use App\Modules\Identity\Services\EffectivePermissionService;
use App\Modules\Identity\Services\RoleLadder;
use App\Modules\Identity\Support\RoleSettingsBackfill;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SectionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Exceptions\RoleDoesNotExist;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** The manager ladder (delegated roles, P1): who may give or take away which role, and to whom. */
class DelegatedRoleAssignmentTest extends TestCase
{
    use RefreshDatabase;

    private const REASON = 'Covering Grade 3 duties this term';

    private const TEACHING = ['homeroom_teacher', 'assistant_teacher', 'subject_teacher'];

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->seed(SectionSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    /** @param  string[]  $sections */
    private function staff(string $role, array $sections = ['primary']): User
    {
        $factory = in_array($role, ['super_admin', 'admin'], true) ? User::factory()->withConfirmedTwoFactor() : User::factory();
        $user = $factory->create();
        $user->assignRole($role);
        $user->sections()->sync(Section::whereIn('code', $sections)->pluck('id'));

        return $user;
    }

    /** @param  string[]  $permissions */
    private function customRole(string $name, array $permissions, bool $flagged = false, int $rank = 10): Role
    {
        $role = Role::create(['name' => $name]);
        $role->syncPermissions($permissions);
        RoleSetting::factory()->create([
            'role_id' => $role->id,
            'label' => ucfirst($name),
            'label_key' => $name,
            'rank' => $rank,
            'managers_may_assign' => $flagged,
        ]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $role;
    }

    private function assign(User $actor, User $target, string $role): TestResponse
    {
        return $this->actingAs($actor)->post(route('identity.user-roles.assign', $target), [
            'role' => $role,
            'reason' => self::REASON,
            'version' => app(EffectivePermissionService::class)->userVersion($target->fresh()),
        ]);
    }

    private function remove(User $actor, User $target, string $role): TestResponse
    {
        return $this->actingAs($actor)->delete(route('identity.user-roles.remove', [$target, $role]), [
            'reason' => self::REASON,
            'version' => app(EffectivePermissionService::class)->userVersion($target->fresh()),
        ]);
    }

    /** @return string[] */
    private function rolesOf(User $user): array
    {
        return $user->fresh()->getRoleNames()->sort()->values()->all();
    }

    // ── Regression: today's job keeps working ────────────────────────────────

    public function test_heads_and_deputies_can_still_assign_and_remove_the_three_teaching_roles(): void
    {
        foreach (['head_of_primary' => 'primary', 'head_of_secondary' => 'igcse', 'deputy_lower_secondary' => 'lower_secondary', 'deputy_upper_secondary' => 'a_level'] as $leaderRole => $section) {
            $leader = $this->staff($leaderRole, [$section]);

            foreach (self::TEACHING as $role) {
                $target = $this->staff('print_coordinator', [$section]);

                $this->assign($leader, $target, $role)->assertSessionHasNoErrors();
                $this->assertContains($role, $this->rolesOf($target), "{$leaderRole} gives {$role}");

                $this->remove($leader, $target, $role)->assertSessionHasNoErrors();
                $this->assertNotContains($role, $this->rolesOf($target), "{$leaderRole} takes {$role}");
            }
        }
    }

    public function test_the_built_in_roles_have_the_agreed_levels_and_flags(): void
    {
        $this->assertSame(0, RoleSetting::count() - Role::count());

        $expected = ['super_admin' => 100, 'admin' => 90, 'head_of_primary' => 70, 'head_of_secondary' => 70, 'deputy_lower_secondary' => 50, 'deputy_upper_secondary' => 50, 'subject_teacher' => 10, 'accountant' => 10, 'parent' => 0];

        foreach ($expected as $name => $rank) {
            $row = RoleSetting::whereIn('role_id', Role::where('name', $name)->pluck('id'))->firstOrFail();
            $this->assertSame($rank, $row->rank, $name);
            $this->assertTrue($row->is_system, $name);
            $this->assertSame(in_array($name, self::TEACHING, true), $row->managers_may_assign, $name);
        }
    }

    public function test_backfill_adds_missing_rows_and_never_changes_an_existing_one(): void
    {
        $custom = Role::create(['name' => 'librarian']);
        $head = RoleSetting::whereIn('role_id', Role::where('name', 'head_of_primary')->pluck('id'))->firstOrFail();
        $head->update(['rank' => 60]);
        RoleSetting::whereIn('role_id', Role::where('name', 'accountant')->pluck('id'))->delete();

        $this->assertSame(2, RoleSettingsBackfill::run());

        $this->assertSame(60, $head->fresh()->rank);
        $row = RoleSetting::where('role_id', $custom->id)->firstOrFail();
        $this->assertFalse($row->is_system);
        $this->assertFalse($row->managers_may_assign);
        $this->assertSame(10, $row->rank);
        $this->assertSame(0, RoleSettingsBackfill::run());
    }

    // ── The ladder ───────────────────────────────────────────────────────────

    public function test_a_deputy_cannot_give_a_head_role_and_a_head_cannot_give_a_deputy_role(): void
    {
        $teacher = $this->staff('subject_teacher', ['lower_secondary']);

        $this->assign($this->staff('deputy_lower_secondary', ['lower_secondary']), $teacher, 'head_of_secondary')->assertForbidden();
        $this->assign($this->staff('head_of_secondary', ['lower_secondary']), $teacher, 'deputy_lower_secondary')->assertForbidden();

        $this->assertSame(['subject_teacher'], $this->rolesOf($teacher));
    }

    public function test_peers_cannot_manage_each_other(): void
    {
        $headOfPrimary = $this->staff('head_of_primary', ['primary']);
        $headOfSecondary = $this->staff('head_of_secondary', ['primary']);
        $deputy = $this->staff('deputy_lower_secondary', ['lower_secondary']);
        $otherDeputy = $this->staff('deputy_upper_secondary', ['lower_secondary']);

        $this->assign($headOfPrimary, $headOfSecondary, 'subject_teacher')->assertForbidden();
        $this->assign($deputy, $otherDeputy, 'subject_teacher')->assertForbidden();
        $this->remove($deputy, $otherDeputy, 'deputy_upper_secondary')->assertForbidden();
    }

    public function test_a_head_can_manage_a_deputy_inside_their_sections_but_not_outside(): void
    {
        $deputy = $this->staff('deputy_lower_secondary', ['lower_secondary']);

        $this->assign($this->staff('head_of_secondary', ['lower_secondary', 'igcse']), $deputy, 'subject_teacher')->assertSessionHasNoErrors();
        $this->assertContains('subject_teacher', $this->rolesOf($deputy));

        $this->assign($this->staff('head_of_secondary', ['igcse']), $deputy, 'assistant_teacher')->assertForbidden();
    }

    public function test_nobody_below_super_admin_gives_or_takes_the_admin_role_or_manages_an_admin(): void
    {
        $teacher = $this->staff('subject_teacher', []);
        $otherAdmin = $this->staff('admin', []);
        $admin = $this->staff('admin', []);

        $this->assign($admin, $teacher, 'admin')->assertForbidden();
        $this->assign($admin, $otherAdmin, 'subject_teacher')->assertForbidden();
        $this->remove($admin, $otherAdmin, 'admin')->assertForbidden();
        $this->assign($admin, $teacher, 'super_admin')->assertForbidden();
        $this->assign($this->staff('head_of_primary'), $teacher, 'admin')->assertForbidden();

        $this->assertSame(['subject_teacher'], $this->rolesOf($teacher));
        $this->assertSame(['admin'], $this->rolesOf($otherAdmin));
    }

    public function test_super_admin_can_give_and_take_the_admin_role(): void
    {
        $teacher = $this->staff('subject_teacher', []);
        $superAdmin = $this->staff('super_admin', []);
        $this->withSession(['auth.password_confirmed_at' => time()]);

        $this->assign($superAdmin, $teacher, 'admin')->assertSessionHasNoErrors();
        $this->assertContains('admin', $this->rolesOf($teacher));
        $this->remove($superAdmin, $teacher, 'admin')->assertSessionHasNoErrors();
        $this->assertNotContains('admin', $this->rolesOf($teacher));
    }

    public function test_admin_can_give_a_head_role_and_any_other_role_below_admin(): void
    {
        $teacher = $this->staff('subject_teacher', []);
        $admin = $this->staff('admin', []);

        foreach (['head_of_primary', 'accountant', 'exam_reviewer'] as $role) {
            $target = $role === 'exam_reviewer' ? $this->staff('deputy_lower_secondary', ['lower_secondary']) : $teacher;
            $this->assign($admin, $target, $role)->assertSessionHasNoErrors();
            $this->assertContains($role, $this->rolesOf($target), $role);
        }
    }

    public function test_nobody_changes_their_own_roles(): void
    {
        $head = $this->staff('head_of_primary');
        $admin = $this->staff('admin', []);

        $this->assign($head, $head, 'subject_teacher')->assertForbidden();
        $this->assign($admin, $admin, 'accountant')->assertForbidden();
        $this->remove($admin, $admin, 'admin')->assertForbidden();
    }

    public function test_a_role_name_in_another_case_is_refused_by_the_action_itself(): void
    {
        $target = $this->staff('subject_teacher', []);

        foreach (['Admin', 'SUPER_ADMIN', 'Subject_Teacher '] as $name) {
            try {
                (new AssignRoleAction)->execute($this->staff('super_admin', []), $target, $name, self::REASON);
                $this->fail("assigned {$name}");
            } catch (\InvalidArgumentException|RoleDoesNotExist) {
                $this->assertSame(['subject_teacher'], $this->rolesOf($target));
            }
        }
    }

    // ── Flag and permissions ─────────────────────────────────────────────────

    public function test_a_head_hands_out_only_flagged_roles_even_when_they_hold_every_permission(): void
    {
        $this->customRole('help_desk', ['students.view'], flagged: false);
        $head = $this->staff('head_of_primary');
        $this->assertTrue($head->can('students.view'));
        $target = $this->staff('subject_teacher');

        $this->assign($head, $target, 'help_desk')->assertForbidden();

        RoleSetting::whereIn('role_id', Role::where('name', 'help_desk')->pluck('id'))->update(['managers_may_assign' => true]);

        $this->assign($head, $target, 'help_desk')->assertSessionHasNoErrors();
        $this->assertContains('help_desk', $this->rolesOf($target));
    }

    public function test_a_flagged_role_can_be_given_even_if_the_head_does_not_hold_all_its_permissions(): void
    {
        $this->customRole('exam_helper', ['examinations.submit'], flagged: true);
        $head = $this->staff('head_of_primary');
        $this->assertFalse($head->can('examinations.submit'));
        $target = $this->staff('subject_teacher');

        $this->assign($head, $target, 'exam_helper')->assertSessionHasNoErrors();

        $this->assertContains('exam_helper', $this->rolesOf($target));
        $event = AuditEvent::where('action', 'role.assigned')->latest('id')->firstOrFail();
        $this->assertTrue($event->after_json['via_flag']);
    }

    public function test_an_admin_needs_to_hold_every_permission_an_unflagged_role_adds(): void
    {
        $this->customRole('plain_role', ['students.view'], flagged: false);
        $this->customRole('purge_role', ['trash.purge'], flagged: false);
        $admin = $this->staff('admin', []);
        $this->assertFalse($admin->can('trash.purge'));
        $target = $this->staff('subject_teacher', []);

        $this->assign($admin, $target, 'plain_role')->assertSessionHasNoErrors();
        $this->assign($admin, $target, 'purge_role')->assertForbidden();

        $this->assertSame(['plain_role', 'subject_teacher'], $this->rolesOf($target));
        $this->assertSame(['trash.purge'], app(RoleLadder::class)->missingPermissions($admin, $target, 'purge_role'));
    }

    public function test_an_admin_can_still_take_away_an_unflagged_role_whose_permissions_the_admin_lacks(): void
    {
        $this->customRole('purge_role', ['trash.purge'], flagged: false);
        $admin = $this->staff('admin', []);
        $target = $this->staff('subject_teacher', []);
        $target->assignRole('purge_role');

        $this->remove($admin, $target, 'purge_role')->assertSessionHasNoErrors();

        $this->assertSame(['subject_teacher'], $this->rolesOf($target));
    }

    public function test_the_ladder_names_the_reason_for_each_refusal(): void
    {
        $ladder = app(RoleLadder::class);
        $admin = $this->staff('admin', []);
        $superAdmin = $this->staff('super_admin', []);
        $teacher = $this->staff('subject_teacher', ['primary']);

        $this->assertSame('self', $ladder->refusal($admin, $admin, 'subject_teacher'));
        $this->assertSame('self', $ladder->refusal($superAdmin, $superAdmin, 'subject_teacher'));
        $this->assertSame('no_permission', $ladder->refusal($teacher, $this->staff('accountant', []), 'subject_teacher'));
        $this->assertSame('target_not_below', $ladder->refusal($admin, $this->staff('admin', []), 'subject_teacher'));
        $this->assertSame('role_not_below', $ladder->refusal($admin, $teacher, 'admin'));
        $this->assertNull($ladder->refusal($admin, $teacher, 'subject_teacher'));
    }

    public function test_a_manager_demoted_before_the_action_runs_is_refused_even_with_a_stale_copy(): void
    {
        $head = $this->staff('head_of_primary', ['primary']);
        $target = $this->staff('print_coordinator', ['primary']);
        $this->assertTrue($head->hasRole('head_of_primary'));

        User::findOrFail($head->id)->removeRole('head_of_primary');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->assertRefused(fn () => (new AssignRoleAction)->execute($head, $target, 'subject_teacher', self::REASON));
        $this->assertSame(['print_coordinator'], $this->rolesOf($target));

        $target->assignRole('subject_teacher');
        $this->assertRefused(fn () => (new RemoveRoleAction)->execute($head, $target, 'subject_teacher', self::REASON));
        $this->assertSame(['print_coordinator', 'subject_teacher'], $this->rolesOf($target));
    }

    private function assertRefused(callable $attempt): void
    {
        try {
            $attempt();
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);

            return;
        }

        $this->fail('The action went through for a demoted manager.');
    }

    public function test_an_admin_cannot_update_email_permissions_deactivate_or_delete_another_admin(): void
    {
        $admin = $this->staff('admin', []);
        $other = $this->staff('admin', []);
        $super = $this->staff('super_admin', []);
        $teacher = $this->staff('subject_teacher', []);

        foreach (['update', 'changeEmail', 'managePermissions', 'deactivate', 'delete'] as $ability) {
            $this->assertFalse($admin->can($ability, $other), "admin may {$ability} another admin");
            $this->assertTrue($super->can($ability, $other), "super_admin may not {$ability} an admin");
        }

        $this->assertFalse($admin->can('reactivate', $other));
        $this->assertTrue($admin->can('update', $admin), 'an admin may still update their own account');
        $this->assertTrue($admin->can('update', $teacher));
        $this->assertTrue($admin->can('deactivate', $teacher));
        $this->assertTrue($admin->can('managePermissions', $teacher));
    }

    public function test_the_backfill_and_the_migration_never_change_a_role_or_its_permissions(): void
    {
        $this->customRole('billing_helper', ['students.view', 'trash.purge'], flagged: true, rank: 30);
        Role::findByName('subject_teacher')->givePermissionTo('trash.purge');
        $admin = $this->staff('admin', []);
        $admin->givePermissionTo('trash.purge');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $snapshot = fn (): array => [
            DB::table('roles')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all(),
            DB::table('role_has_permissions')->orderBy('role_id')->orderBy('permission_id')->get()->map(fn ($r) => (array) $r)->all(),
            DB::table('model_has_permissions')->orderBy('permission_id')->orderBy('model_id')->get()->map(fn ($r) => (array) $r)->all(),
            DB::table('model_has_roles')->orderBy('role_id')->orderBy('model_id')->get()->map(fn ($r) => (array) $r)->all(),
        ];
        $before = $snapshot();
        $rolesBefore = Role::count();

        RoleSettingsBackfill::run();
        $this->assertSame($before, $snapshot());

        Schema::drop('role_settings');
        (require database_path('migrations/2027_01_06_000001_create_role_settings_table.php'))->up();

        $this->assertSame($before, $snapshot());
        $this->assertSame($rolesBefore, DB::table('role_settings')->count());
        $this->assertSame(
            ['rank' => 10, 'is_system' => 0, 'managers_may_assign' => 0],
            (array) DB::table('role_settings')->where('role_id', Role::findByName('billing_helper')->id)->first(['rank', 'is_system', 'managers_may_assign']),
            'a role the migration finds that is not built in becomes a plain custom role',
        );
        $this->assertSame(1, (int) DB::table('role_settings')->where('role_id', Role::findByName('subject_teacher')->id)->value('managers_may_assign'));
        $this->assertSame(70, (int) DB::table('role_settings')->where('role_id', Role::findByName('head_of_primary')->id)->value('rank'));
    }

    public function test_a_custom_leader_role_never_outranks_a_deputy_and_a_deputy_can_give_it_when_flagged(): void
    {
        $this->customRole('exam_officer', ['students.view'], flagged: true, rank: 30);
        $deputy = $this->staff('deputy_lower_secondary', ['lower_secondary']);
        $leader = $this->staff('subject_teacher', ['lower_secondary']);
        $leader->assignRole('exam_officer');

        $this->assertSame(30, app(RoleLadder::class)->rankOfUser($leader->fresh()));
        $this->assertSame(10, app(RoleLadder::class)->rankOfUser($this->staff('subject_teacher')));

        $this->assign($deputy, $this->staff('subject_teacher', ['lower_secondary']), 'exam_officer')->assertSessionHasNoErrors();
        // The holder of a custom leader role is still below the deputy, and above a plain teacher.
        $this->assign($leader, $this->staff('accountant', ['lower_secondary']), 'subject_teacher')->assertForbidden();
    }

    public function test_a_role_without_settings_is_treated_as_staff_level_and_not_flagged(): void
    {
        Role::create(['name' => 'legacy_role']);
        $ladder = app(RoleLadder::class);

        $this->assertSame(10, $ladder->rankOfRole('legacy_role'));
        $this->assertFalse($ladder->isFlagged('legacy_role'));
        $this->assertTrue($ladder->isFlagged('subject_teacher'));
    }

    // ── Sections, removal, race ──────────────────────────────────────────────

    public function test_heads_stay_inside_their_own_sections(): void
    {
        $head = $this->staff('head_of_primary', ['primary']);

        $this->assign($head, $this->staff('subject_teacher', ['lower_secondary']), 'homeroom_teacher')->assertForbidden();
        $this->assign($head, $this->staff('subject_teacher', []), 'homeroom_teacher')->assertForbidden();
        $this->assign($head, $this->staff('subject_teacher', ['primary', 'igcse']), 'homeroom_teacher')->assertForbidden();
    }

    public function test_a_head_cannot_take_away_a_role_that_is_not_flagged(): void
    {
        $target = $this->staff('accountant', ['primary']);

        $this->remove($this->staff('head_of_primary'), $target, 'accountant')->assertForbidden();

        $this->assertSame(['accountant'], $this->rolesOf($target));
    }

    public function test_a_manager_who_lost_the_ability_before_submitting_is_refused(): void
    {
        $head = $this->staff('head_of_primary');
        $target = $this->staff('subject_teacher');

        $head->update(['is_active' => false]);
        $this->assign($head->fresh(), $target, 'homeroom_teacher');
        $this->assertSame(['subject_teacher'], $this->rolesOf($target));

        $head->update(['is_active' => true]);
        $head->removeRole('head_of_primary');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->assign($head->fresh(), $target, 'homeroom_teacher')->assertForbidden();
        $this->assertSame(['subject_teacher'], $this->rolesOf($target));
    }

    public function test_the_panel_offers_a_head_only_what_the_ladder_allows(): void
    {
        $this->customRole('help_desk', ['students.view'], flagged: false);
        $head = $this->staff('head_of_primary');
        $target = $this->staff('print_coordinator');

        $response = $this->actingAs($head)->get(route('staff.show', $target));

        $response->assertInertia(fn ($page) => $page->where('assignableRoles', ['homeroom_teacher', 'assistant_teacher', 'subject_teacher']));
    }
}
