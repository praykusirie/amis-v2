<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\YearGroup;
use App\Modules\Identity\Actions\AssignRoleAction;
use App\Modules\Identity\Actions\ChangeRoleDefaultsAction;
use App\Modules\Identity\Actions\GrantPermissionAction;
use App\Modules\Identity\Actions\RemoveRoleAction;
use App\Modules\Identity\Actions\ResetUserPermissionsAction;
use App\Modules\Identity\Actions\RevokePermissionAction;
use App\Modules\Identity\Services\EffectivePermissionService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SectionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** Ways around the access rules found in review. */
class AccessEscalationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->seed(SectionSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function staff(string $role): User
    {
        $factory = in_array($role, ['super_admin', 'admin'], true)
            ? User::factory()->withConfirmedTwoFactor()
            : User::factory();
        $user = $factory->create();
        $user->assignRole($role);

        return $user;
    }

    /** @return array{reason: string, version: string} */
    private function body(User $target): array
    {
        return [
            'reason' => 'Reason long enough to pass',
            'version' => app(EffectivePermissionService::class)->userVersion($target->fresh()),
        ];
    }

    private function confirmed(User $actor): static
    {
        return $this->actingAs($actor)->withSession(['auth.password_confirmed_at' => time()]);
    }

    public function test_admin_cannot_reset_away_a_revoke_of_a_pinned_permission(): void
    {
        $restricted = $this->staff('admin');
        (new RevokePermissionAction)->execute($this->staff('super_admin'), $restricted, 'permissions.user.manage');

        $this->confirmed($this->staff('admin'))
            ->post(route('identity.user-permissions.reset', $restricted), $this->body($restricted))
            ->assertSessionHasErrors('permission');

        $this->assertFalse($restricted->fresh()->can('permissions.user.manage'));
    }

    public function test_admin_cannot_reset_away_a_revoke_of_a_permission_they_do_not_hold(): void
    {
        $superAdmin = $this->staff('super_admin');
        $actor = $this->staff('admin');
        $target = $this->staff('admin');
        (new RevokePermissionAction)->execute($superAdmin, $actor, 'sms.send');
        (new RevokePermissionAction)->execute($superAdmin, $target, 'sms.send');

        $this->confirmed($actor)
            ->post(route('identity.user-permissions.reset', $target), $this->body($target))
            ->assertSessionHasErrors('permission');

        $this->assertFalse($target->fresh()->can('sms.send'));
    }

    public function test_admin_cannot_grant_reset_or_remove_roles_on_a_super_admin(): void
    {
        $target = $this->staff('super_admin');
        $this->confirmed($this->staff('admin'));

        $this->post(route('identity.user-permissions.grant', $target), [...$this->body($target), 'permission' => 'students.view'])
            ->assertForbidden();
        $this->post(route('identity.user-permissions.reset', $target), $this->body($target))->assertForbidden();
        $this->delete(route('identity.user-roles.remove', [$target, 'super_admin']), $this->body($target))
            ->assertSessionHasErrors('role');

        $this->assertTrue($target->fresh()->hasRole('super_admin'));
    }

    public function test_a_granted_staff_manage_cannot_edit_admins_or_leaders(): void
    {
        $holder = $this->staff('subject_teacher');
        $holder->givePermissionTo('staff.manage', 'staff.view');

        foreach (['admin', 'head_of_primary', 'deputy_lower_secondary'] as $role) {
            $target = $this->staff($role);

            $this->actingAs($holder)
                ->patch(route('staff.update', $target), ['name' => $target->name, 'email' => "taken-{$role}@example.com"])
                ->assertForbidden();

            $this->assertSame($target->email, $target->fresh()->email);
        }

        $this->assertTrue($holder->can('update', $this->staff('subject_teacher')));
        $this->assertTrue($this->staff('admin')->can('update', $this->staff('head_of_primary')));
    }

    public function test_granting_back_a_revoked_role_default_leaves_no_direct_grant(): void
    {
        $superAdmin = $this->staff('super_admin');
        $target = $this->staff('homeroom_teacher');
        (new RevokePermissionAction)->execute($superAdmin, $target, 'results.save');

        (new GrantPermissionAction)->execute($superAdmin, $target, 'results.save');

        $this->assertTrue($target->fresh()->can('results.save'));
        $this->assertSame([], $target->permissions()->pluck('name')->all());
    }

    public function test_audit_keeps_the_empty_lists_after_a_reset(): void
    {
        $superAdmin = $this->staff('super_admin');
        $target = $this->staff('homeroom_teacher');
        (new RevokePermissionAction)->execute($superAdmin, $target, 'results.save', 'Reason long enough to pass');

        (new ResetUserPermissionsAction)->execute($superAdmin, $target, 'Reason long enough to pass');

        $after = AuditEvent::where('action', 'permission.reset_to_defaults')->sole()->after_json;
        $this->assertSame([], $after['revokes']);
        $this->assertSame([], $after['grants']);
    }

    public function test_no_permission_panel_on_a_super_admin_profile(): void
    {
        $this->confirmed($this->staff('super_admin'))
            ->get(route('staff.show', $this->staff('super_admin')))
            ->assertInertia(fn ($page) => $page->where('canManageUserPermissions', false));
    }

    public function test_head_gets_a_form_error_not_a_403_from_the_class_staff_screen(): void
    {
        $head = $this->staff('head_of_primary');
        $sectionId = Section::where('code', 'primary')->value('id');
        $head->sections()->attach($sectionId);
        $class = SchoolClass::factory()->create([
            'year_group_id' => YearGroup::factory()->create(['section_id' => $sectionId])->id,
        ]);
        $sectionless = $this->staff('subject_teacher');

        $this->actingAs($head)
            ->post(route('class-staff.store', $class), ['user_id' => $sectionless->id, 'role' => 'assistant'])
            ->assertSessionHasErrors('staff');

        $this->assertFalse($sectionless->fresh()->hasRole('assistant_teacher'));
    }

    public function test_admin_cannot_assign_super_admin_by_changing_the_case(): void
    {
        $admin = $this->staff('admin');

        $this->actingAs($admin)
            ->post(route('identity.user-roles.assign', $admin), [...$this->body($admin), 'role' => 'Super_Admin'])
            ->assertSessionHasErrors('role');

        $this->assertFalse($admin->fresh()->hasRole('super_admin'));
    }

    public function test_admin_cannot_create_a_super_admin_by_changing_the_case(): void
    {
        $this->actingAs($this->staff('admin'))
            ->post(route('staff.store'), ['name' => 'New Person', 'email' => 'new.person@example.com', 'role' => 'Super_Admin'])
            ->assertSessionHasErrors('role');

        $this->assertDatabaseMissing('users', ['email' => 'new.person@example.com']);
    }

    public function test_the_assign_action_refuses_a_role_name_in_another_case(): void
    {
        $admin = $this->staff('admin');

        try {
            (new AssignRoleAction)->execute($admin, $this->staff('subject_teacher'), 'Super_Admin');
            $this->fail('A role name in another case was accepted.');
        } catch (\InvalidArgumentException) {
            $this->assertSame(0, User::role('super_admin')->count());
        }
    }

    public function test_role_toggles_refuse_names_in_another_case(): void
    {
        $this->confirmed($this->staff('super_admin'));

        foreach ([['subject_teacher', 'Trash.Purge'], ['Parent', 'students.view']] as [$role, $permission]) {
            $this->patch(route('identity.role-permissions.update', $role), [
                'permissions' => [$permission],
                'reason' => 'Reason long enough to pass',
                'version' => app(EffectivePermissionService::class)->roleVersion(Role::findByName(strtolower($role))),
            ])->assertSessionHasErrors();
        }

        $this->assertFalse(Role::findByName('subject_teacher')->hasPermissionTo('trash.purge'));
        $this->assertCount(0, Role::findByName('parent')->permissions);
    }

    public function test_grant_refuses_a_permission_name_in_another_case(): void
    {
        $target = $this->staff('subject_teacher');

        $this->confirmed($this->staff('super_admin'))
            ->post(route('identity.user-permissions.grant', $target), [...$this->body($target), 'permission' => 'Trash.Purge'])
            ->assertSessionHasErrors('permission');

        $this->assertFalse($target->fresh()->can('trash.purge'));
    }

    public function test_a_granted_staff_manage_cannot_change_anothers_email(): void
    {
        $holder = $this->staff('subject_teacher');
        $holder->givePermissionTo('staff.manage', 'staff.view');
        $target = $this->staff('accountant');

        $this->actingAs($holder)
            ->patch(route('staff.update', $target), ['name' => $target->name, 'email' => 'taken@example.com'])
            ->assertForbidden();
        $this->assertSame($target->email, $target->fresh()->email);

        $this->actingAs($this->staff('admin'))
            ->patch(route('staff.update', $target), ['name' => $target->name, 'email' => 'moved@example.com'])
            ->assertSessionHasNoErrors();
        $this->assertSame('moved@example.com', $target->fresh()->email);
    }

    public function test_a_delegated_non_admin_cannot_grant_or_restore_sensitive_permissions(): void
    {
        $superAdmin = $this->staff('super_admin');
        $delegate = $this->staff('subject_teacher');
        $delegate->givePermissionTo('permissions.user.manage', 'sms.send');
        $target = $this->staff('accountant');
        $this->confirmed($delegate);

        $this->post(route('identity.user-permissions.grant', $target), [...$this->body($target), 'permission' => 'sms.send'])
            ->assertSessionHasErrors('permission');

        (new RevokePermissionAction)->execute($superAdmin, $target, 'sms.send');
        $this->post(route('identity.user-permissions.reset', $target), $this->body($target))
            ->assertSessionHasErrors('permission');

        $this->assertFalse($target->fresh()->can('sms.send'));
    }

    public function test_a_delegated_non_admin_cannot_toggle_sensitive_permissions_on_a_role(): void
    {
        $delegate = $this->staff('head_of_primary');
        $delegate->givePermissionTo('roles.manage');
        $admin = Role::findByName('admin')->permissions->pluck('name')->all();

        foreach ([
            ['subject_teacher', [...Role::findByName('subject_teacher')->permissions->pluck('name')->all(), 'staff.roles.assign_limited']],
            ['admin', array_values(array_diff($admin, ['staff.manage']))],
        ] as [$role, $permissions]) {
            try {
                (new ChangeRoleDefaultsAction)->execute($delegate, $role, $permissions, 'Reason long enough to pass');
                $this->fail("A delegated non-admin changed a sensitive permission on {$role}.");
            } catch (\InvalidArgumentException) {
                app(PermissionRegistrar::class)->forgetCachedPermissions();
            }
        }

        $this->assertFalse(Role::findByName('subject_teacher')->hasPermissionTo('staff.roles.assign_limited'));
        $this->assertTrue(Role::findByName('admin')->hasPermissionTo('staff.manage'));
    }

    public function test_removing_super_admin_also_drops_super_admin_only_grants(): void
    {
        $superAdmin = $this->staff('super_admin');
        $target = $this->staff('super_admin');
        (new GrantPermissionAction)->execute($superAdmin, $target, 'trash.purge', 'Reason long enough to pass');

        (new RemoveRoleAction)->execute($superAdmin, $target, 'super_admin', 'Reason long enough to pass');

        $this->assertFalse($target->fresh()->can('trash.purge'));
        $this->assertSame(['trash.purge'], AuditEvent::where('action', 'role.removed')->sole()->after_json['grants_removed']);
    }
}
