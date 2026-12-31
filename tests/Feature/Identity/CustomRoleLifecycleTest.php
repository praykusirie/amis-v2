<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\Section;
use App\Modules\Identity\Actions\CreateRoleAction;
use App\Modules\Identity\Actions\DeleteRoleAction;
use App\Modules\Identity\Actions\UpdateRoleAction;
use App\Modules\Identity\Models\RoleSetting;
use App\Modules\Identity\Services\EffectivePermissionService;
use App\Modules\Identity\Services\RoleLadder;
use App\Modules\Identity\Support\RoleRuleViolation;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SectionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** Custom roles (delegated roles, P2a): create, edit, delete, and every rule about names, permissions, levels and holders. */
class CustomRoleLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private const REASON = 'Library staff need their own role';

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->seed(SectionSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function staff(string $role): User
    {
        $factory = in_array($role, ['super_admin', 'admin'], true) ? User::factory()->withConfirmedTwoFactor() : User::factory();
        $user = $factory->create();
        $user->assignRole($role);

        return $user;
    }

    /** @param  array<string, mixed>  $overrides */
    private function createRole(User $actor, array $overrides = [], bool $confirmed = true): TestResponse
    {
        $request = $confirmed ? $this->actingAs($actor)->withSession(['auth.password_confirmed_at' => time()]) : $this->actingAs($actor);

        return $request->post(route('identity.roles.store'), [
            'label' => 'Librarian',
            'level' => 'staff',
            'permissions' => ['students.view'],
            'reason' => self::REASON,
            ...$overrides,
        ]);
    }

    /** @param  array<string, mixed>  $overrides */
    private function updateRole(User $actor, string $role, array $overrides = []): TestResponse
    {
        $current = Role::findByName($role);
        $setting = RoleSetting::where('role_id', $current->id)->firstOrFail();

        return $this->actingAs($actor)->withSession(['auth.password_confirmed_at' => time()])->patch(route('identity.roles.update', $role), [
            'label' => $setting->label,
            'description' => $setting->description,
            'level' => $setting->rank >= 30 ? 'leader' : 'staff',
            'managers_may_assign' => $setting->managers_may_assign,
            'permissions' => $current->permissions()->pluck('name')->all(),
            'reason' => self::REASON,
            'version' => app(EffectivePermissionService::class)->roleVersion($current),
            ...$overrides,
        ]);
    }

    private function deleteRole(User $actor, string $role): TestResponse
    {
        return $this->actingAs($actor)->withSession(['auth.password_confirmed_at' => time()])
            ->delete(route('identity.roles.destroy', $role), ['reason' => self::REASON]);
    }

    // ── Create ────────────────────────────────────────────────────────────────

    public function test_an_admin_creates_a_role_with_its_settings_permissions_and_audit_row(): void
    {
        $admin = $this->staff('admin');

        $this->createRole($admin, ['label' => 'Exam  Officer', 'description' => 'Looks after exam papers', 'level' => 'leader', 'permissions' => ['students.view', 'planning.view']])
            ->assertSessionHasNoErrors();

        $role = Role::findByName('exam_officer');
        $setting = RoleSetting::where('role_id', $role->id)->sole();
        $this->assertSame('Exam Officer', $setting->label);
        $this->assertSame(30, $setting->rank);
        $this->assertFalse($setting->is_system);
        $this->assertFalse($setting->managers_may_assign);
        $this->assertSame($admin->id, $setting->created_by_user_id);
        $this->assertEqualsCanonicalizing(['students.view', 'planning.view'], $role->permissions()->pluck('name')->all());

        $event = AuditEvent::where('action', 'role.created')->sole();
        $this->assertSame(['role', 'label', 'level', 'managers_may_assign', 'permissions', 'actor_roles', 'reason'], array_keys($event->after_json));
        $this->assertSame(self::REASON, $event->after_json['reason']);
    }

    public function test_a_super_admin_can_create_a_role_too(): void
    {
        $this->createRole($this->staff('super_admin'))->assertSessionHasNoErrors();

        $this->assertTrue(Role::where('name', 'librarian')->exists());
    }

    public function test_only_people_with_roles_manage_can_create_roles(): void
    {
        foreach (['head_of_primary', 'deputy_lower_secondary', 'subject_teacher', 'accountant'] as $role) {
            $this->createRole($this->staff($role))->assertForbidden();
        }

        $this->assertSame(0, RoleSetting::where('is_system', false)->count());
    }

    public function test_creating_a_role_needs_a_recent_password_confirmation(): void
    {
        $this->createRole($this->staff('admin'), confirmed: false)->assertRedirect(route('password.confirm'));

        $this->assertFalse(Role::where('name', 'librarian')->exists());
    }

    public function test_a_request_cannot_set_the_name_rank_system_flag_or_creator(): void
    {
        $other = $this->staff('subject_teacher');

        $this->createRole($this->staff('admin'), [
            'name' => 'super_admin', 'rank' => 100, 'is_system' => true, 'created_by_user_id' => $other->id, 'id' => 1, 'guard_name' => 'api',
        ])->assertSessionHasNoErrors();

        $role = Role::findByName('librarian');
        $setting = RoleSetting::where('role_id', $role->id)->sole();
        $this->assertSame('web', $role->guard_name);
        $this->assertSame(10, $setting->rank);
        $this->assertFalse($setting->is_system);
        $this->assertNotSame($other->id, $setting->created_by_user_id);
    }

    public function test_the_reason_is_required(): void
    {
        $this->createRole($this->staff('admin'), ['reason' => 'too short'])->assertSessionHasErrors('reason');
        $this->assertFalse(Role::where('name', 'librarian')->exists());
    }

    // ── Names ─────────────────────────────────────────────────────────────────

    public function test_look_alike_reserved_and_malformed_names_are_refused(): void
    {
        $admin = $this->staff('admin');
        $bad = [
            'Head_Of_Primary', 'head of primary', 'HEAD-OF-PRIMARY', 'Head  Of   Primary', ' Subject Teacher ',
            'Administration Officer', 'Superintendent', 'Parent Liaison', 'Deputy_Head', 'System Admin', 'Accountant Assistant',
            'Hеad Of Primary', // Cyrillic е
            'Librarian!', 'Li', str_repeat('a', 41), 'Library 📚', "Libr\u{200B}arian", '-Librarian',
        ];

        foreach ($bad as $label) {
            $this->createRole($admin, ['label' => $label])->assertSessionHasErrors('label');
        }

        $this->assertSame(0, RoleSetting::where('is_system', false)->count());
        $this->assertSame(0, Role::whereNotIn('name', RolesAndPermissionsSeeder::BUILT_IN_ROLES)->count());
    }

    public function test_two_labels_that_look_the_same_cannot_both_exist(): void
    {
        $admin = $this->staff('admin');
        $this->createRole($admin, ['label' => 'Exam Officer'])->assertSessionHasNoErrors();

        foreach (['exam officer', 'EXAM  OFFICER', 'Exam-Officer', 'exam_officer'] as $label) {
            $this->createRole($admin, ['label' => $label])->assertSessionHasErrors('label');
        }

        $this->assertSame(1, RoleSetting::where('is_system', false)->count());
    }

    public function test_there_is_a_cap_on_custom_roles(): void
    {
        $admin = $this->staff('admin');
        foreach (range(1, 40) as $i) {
            (new CreateRoleAction)->execute($admin, ['label' => "Helper $i", 'level' => 'staff', 'permissions' => []], self::REASON);
        }

        $this->createRole($admin, ['label' => 'One too many'])->assertSessionHasErrors('label');
        $this->assertSame(40, RoleSetting::where('is_system', false)->count());
    }

    // ── What a new role may hold ──────────────────────────────────────────────

    public function test_an_admin_cannot_give_a_new_role_what_they_do_not_hold_or_what_is_pinned_or_reserved(): void
    {
        $admin = $this->staff('admin');
        $this->assertFalse($admin->can('trash.purge'));

        foreach (['trash.purge', 'sms.manage', 'staff.manage', 'permissions.user.manage', 'roles.manage'] as $permission) {
            $this->createRole($admin, ['label' => 'Test role', 'permissions' => ['students.view', $permission]])->assertSessionHasErrors('permissions');
        }

        $this->assertFalse(Role::where('name', 'test_role')->exists());
    }

    public function test_admin_floor_permissions_are_refused_below_admin(): void
    {
        $this->createRole($this->staff('super_admin'), ['permissions' => ['sms.center']])->assertSessionHasErrors('permissions');
    }

    public function test_a_level_above_the_creator_is_refused(): void
    {
        $admin = $this->staff('admin');
        $this->assertSame(90, app(RoleLadder::class)->rankOfUser($admin));

        $this->createRole($admin, ['level' => 'owner'])->assertSessionHasErrors('level');
        $this->createRole($admin, ['level' => 'admin'])->assertSessionHasErrors('level');
    }

    // ── The managers-may-assign flag ──────────────────────────────────────────

    public function test_a_role_with_sensitive_permissions_cannot_be_flagged(): void
    {
        $admin = $this->staff('admin');

        $this->createRole($admin, ['label' => 'Cashier', 'permissions' => ['accounts.manage'], 'managers_may_assign' => true])
            ->assertSessionHasErrors('managers_may_assign');
        $this->assertFalse(Role::where('name', 'cashier')->exists());

        $this->createRole($admin, ['label' => 'Cashier', 'permissions' => ['accounts.manage'], 'managers_may_assign' => false])
            ->assertSessionHasNoErrors();
        $this->updateRole($admin, 'cashier', ['managers_may_assign' => true])->assertSessionHasErrors('managers_may_assign');
        $this->assertFalse(RoleSetting::where('label', 'Cashier')->value('managers_may_assign'));
    }

    public function test_a_flagged_custom_role_can_be_handed_out_by_a_head_and_an_unflagged_one_cannot(): void
    {
        $admin = $this->staff('admin');
        $this->createRole($admin, ['label' => 'Library Helper', 'managers_may_assign' => true])->assertSessionHasNoErrors();
        $this->createRole($admin, ['label' => 'Lab Helper'])->assertSessionHasNoErrors();

        $head = $this->staff('head_of_primary');
        $head->sections()->sync(Section::where('code', 'primary')->pluck('id'));
        $teacher = $this->staff('subject_teacher');
        $teacher->sections()->sync(Section::where('code', 'primary')->pluck('id'));
        $version = fn () => app(EffectivePermissionService::class)->userVersion($teacher->fresh());

        $this->actingAs($head)->post(route('identity.user-roles.assign', $teacher), ['role' => 'library_helper', 'reason' => self::REASON, 'version' => $version()])
            ->assertSessionHasNoErrors();
        $this->actingAs($head)->post(route('identity.user-roles.assign', $teacher), ['role' => 'lab_helper', 'reason' => self::REASON, 'version' => $version()])
            ->assertForbidden();

        $this->assertEqualsCanonicalizing(['subject_teacher', 'library_helper'], $teacher->fresh()->getRoleNames()->all());
    }

    // ── Edit ──────────────────────────────────────────────────────────────────

    public function test_editing_changes_label_level_flag_and_permissions_but_never_the_stored_name(): void
    {
        $admin = $this->staff('admin');
        $this->createRole($admin, ['label' => 'Librarian'])->assertSessionHasNoErrors();

        $this->updateRole($admin, 'librarian', [
            'label' => 'Head Librarian', 'description' => 'Runs the library', 'level' => 'leader', 'managers_may_assign' => true, 'permissions' => ['students.view', 'planning.view'],
        ])->assertSessionHasNoErrors();

        $role = Role::findByName('librarian');
        $setting = RoleSetting::where('role_id', $role->id)->sole();
        $this->assertSame('Head Librarian', $setting->label);
        $this->assertSame(30, $setting->rank);
        $this->assertTrue($setting->managers_may_assign);
        $this->assertEqualsCanonicalizing(['students.view', 'planning.view'], $role->permissions()->pluck('name')->all());
        $this->assertSame('head librarian', $setting->label_key);
        $this->assertFalse(Role::where('name', 'head_librarian')->exists());

        $event = AuditEvent::where('action', 'role.updated')->sole();
        $this->assertSame('Librarian', $event->before_json['label']);
        $this->assertSame(10, $event->before_json['rank']);
    }

    public function test_raising_a_role_with_holders_from_staff_to_leader_is_audited_with_both_ranks(): void
    {
        $admin = $this->staff('admin');
        $this->createRole($admin)->assertSessionHasNoErrors();
        $holder = $this->staff('accountant');
        $holder->assignRole('librarian');

        $this->updateRole($admin, 'librarian', ['level' => 'leader', 'description' => 'A private note that must stay out of the audit log'])->assertSessionHasNoErrors();

        $event = AuditEvent::where('action', 'role.updated')->sole();
        $this->assertSame(10, $event->before_json['rank']);
        $this->assertSame(30, $event->after_json['rank']);
        $this->assertTrue($event->after_json['description_changed']);
        $this->assertStringNotContainsString('private note', json_encode([$event->before_json, $event->after_json]));
        $this->assertSame(30, app(RoleLadder::class)->rankOfUser($holder->fresh()));
    }

    public function test_one_admin_may_edit_a_custom_role_another_admin_made_but_never_one_at_or_above_their_level(): void
    {
        $this->createRole($this->staff('admin'))->assertSessionHasNoErrors();
        $this->updateRole($this->staff('admin'), 'librarian', ['label' => 'Library Lead'])->assertSessionHasNoErrors();

        $high = Role::create(['name' => 'odd_high_role']);
        RoleSetting::factory()->create(['role_id' => $high->id, 'label' => 'Odd high role', 'label_key' => 'odd high role', 'rank' => 95, 'is_system' => false]);

        $this->updateRole($this->staff('admin'), 'odd_high_role', ['label' => 'Changed'])->assertForbidden();
        $this->deleteRole($this->staff('admin'), 'odd_high_role')->assertForbidden();
        $this->assertSame('Odd high role', RoleSetting::where('role_id', $high->id)->value('label'));
    }

    public function test_editing_with_a_stale_version_saves_nothing(): void
    {
        $admin = $this->staff('admin');
        $this->createRole($admin)->assertSessionHasNoErrors();
        $stale = app(EffectivePermissionService::class)->roleVersion(Role::findByName('librarian'));

        $this->updateRole($admin, 'librarian', ['label' => 'Library Lead'])->assertSessionHasNoErrors();
        $this->updateRole($admin, 'librarian', ['label' => 'Library Boss', 'version' => $stale])->assertSessionHasErrors();

        $this->assertSame('Library Lead', RoleSetting::where('role_id', Role::findByName('librarian')->id)->value('label'));
    }

    public function test_built_in_roles_cannot_be_edited_here(): void
    {
        $admin = $this->staff('admin');
        $super = $this->staff('super_admin');

        foreach (['subject_teacher', 'head_of_primary', 'admin', 'super_admin', 'parent'] as $role) {
            foreach ([$admin, $super] as $actor) {
                $this->updateRole($actor, $role, ['label' => 'Renamed'])->assertSessionHasErrors('role');
            }
        }

        $this->assertSame('Subject teacher', RoleSetting::where('role_id', Role::findByName('subject_teacher')->id)->value('label'));
    }

    public function test_a_role_cannot_be_edited_by_someone_who_may_not_manage_roles(): void
    {
        $this->createRole($this->staff('admin'))->assertSessionHasNoErrors();

        $this->updateRole($this->staff('head_of_primary'), 'librarian', ['label' => 'Hacked'])->assertForbidden();
        $this->assertSame('Librarian', RoleSetting::where('role_id', Role::findByName('librarian')->id)->value('label'));
    }

    public function test_an_unknown_role_is_a_404(): void
    {
        $this->updateRole($this->staff('admin'), 'subject_teacher')->assertSessionHasErrors('role');
        $this->actingAs($this->staff('admin'))->withSession(['auth.password_confirmed_at' => time()])
            ->patch(route('identity.roles.update', 'no_such_role'), [
                'label' => 'Anything', 'level' => 'staff', 'permissions' => [], 'reason' => self::REASON, 'version' => 'x',
            ])->assertNotFound();
    }

    public function test_editing_cannot_add_what_the_editor_lacks_or_reuse_another_roles_name(): void
    {
        $admin = $this->staff('admin');
        $this->createRole($admin, ['label' => 'Librarian'])->assertSessionHasNoErrors();
        $this->createRole($admin, ['label' => 'Lab Helper'])->assertSessionHasNoErrors();

        $this->updateRole($admin, 'librarian', ['permissions' => ['students.view', 'trash.purge']])->assertSessionHasErrors('permissions');
        $this->updateRole($admin, 'librarian', ['label' => 'lab  helper'])->assertSessionHasErrors('label');

        $this->assertSame(['students.view'], Role::findByName('librarian')->permissions()->pluck('name')->all());
        $this->assertSame('Librarian', RoleSetting::where('role_id', Role::findByName('librarian')->id)->value('label'));
    }

    public function test_the_actions_check_the_policy_themselves_and_not_only_the_form(): void
    {
        $this->createRole($this->staff('admin'))->assertSessionHasNoErrors();
        $head = $this->staff('head_of_primary');
        $this->assertFalse($head->can('roles.manage'));

        $this->expectException(AuthorizationException::class);
        (new DeleteRoleAction)->execute($head, 'librarian', self::REASON);
    }

    public function test_the_update_and_create_actions_refuse_a_head_without_roles_manage(): void
    {
        $this->createRole($this->staff('admin'))->assertSessionHasNoErrors();
        $head = $this->staff('head_of_primary');
        $data = ['label' => 'Librarian Two', 'level' => 'staff', 'permissions' => [], 'managers_may_assign' => false];

        foreach ([
            fn () => (new CreateRoleAction)->execute($head, $data, self::REASON),
            fn () => (new UpdateRoleAction)->execute($head, 'librarian', $data, self::REASON),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('A head without roles.manage went through.');
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame('Librarian', RoleSetting::where('role_id', Role::findByName('librarian')->id)->value('label'));
    }

    public function test_someone_trusted_with_roles_manage_still_cannot_give_a_role_what_they_lack(): void
    {
        $head = $this->staff('head_of_primary');
        $head->givePermissionTo('roles.manage');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->assertFalse($head->can('examinations.submit'));

        try {
            (new CreateRoleAction)->execute($head, ['label' => 'Exam Helper', 'level' => 'staff', 'permissions' => ['examinations.submit']], self::REASON);
            $this->fail('The role was created with a permission its creator lacks.');
        } catch (RoleRuleViolation $e) {
            $this->assertStringContainsString('cannot add a permission you do not hold', $e->getMessage());
        }

        $this->assertFalse(Role::where('name', 'exam_helper')->exists());
    }

    public function test_even_a_super_admin_cannot_put_a_pinned_permission_on_a_role(): void
    {
        $this->createRole($this->staff('super_admin'), ['permissions' => ['students.view', 'roles.manage']])->assertSessionHasErrors('permissions');
        $this->createRole($this->staff('super_admin'), ['permissions' => ['trash.purge']])->assertSessionHasErrors('permissions');

        $this->assertFalse(Role::where('name', 'librarian')->exists());
    }

    // ── Delete ────────────────────────────────────────────────────────────────

    public function test_a_role_nobody_holds_can_be_deleted_and_leaves_an_audit_row(): void
    {
        $admin = $this->staff('admin');
        $this->createRole($admin)->assertSessionHasNoErrors();
        $roleId = Role::findByName('librarian')->id;

        $this->deleteRole($admin, 'librarian')->assertSessionHasNoErrors();

        $this->assertFalse(Role::where('name', 'librarian')->exists());
        $this->assertSame(0, RoleSetting::where('role_id', $roleId)->count());
        $event = AuditEvent::where('action', 'role.deleted')->sole();
        $this->assertSame('librarian', $event->before_json['role']);
        $this->assertSame(self::REASON, $event->after_json['reason']);
    }

    public function test_a_role_somebody_holds_cannot_be_deleted(): void
    {
        $admin = $this->staff('admin');
        $this->createRole($admin)->assertSessionHasNoErrors();
        $this->staff('subject_teacher')->assignRole('librarian');
        $this->staff('accountant')->assignRole('librarian');

        $this->deleteRole($admin, 'librarian')->assertSessionHasErrors(['role' => '2 people hold this role. Move them first.']);

        $this->assertTrue(Role::where('name', 'librarian')->exists());
        $this->assertSame(0, AuditEvent::where('action', 'role.deleted')->count());
    }

    public function test_a_role_with_one_holder_reads_naturally(): void
    {
        $admin = $this->staff('admin');
        $this->createRole($admin)->assertSessionHasNoErrors();
        $this->staff('subject_teacher')->assignRole('librarian');

        $this->deleteRole($admin, 'librarian')->assertSessionHasErrors(['role' => '1 person holds this role. Move them first.']);
    }

    public function test_built_in_roles_cannot_be_deleted(): void
    {
        foreach (['subject_teacher', 'head_of_primary', 'admin', 'super_admin', 'parent'] as $role) {
            $this->deleteRole($this->staff('super_admin'), $role)->assertSessionHasErrors('role');
            $this->assertTrue(Role::where('name', $role)->exists(), $role);
        }
    }

    // ── What admin may do on the role defaults screen now ─────────────────────

    public function test_an_admin_can_edit_the_defaults_of_a_role_below_admin_but_not_admin_or_super_admin(): void
    {
        $admin = $this->staff('admin');
        $version = fn (string $role) => app(EffectivePermissionService::class)->roleVersion(Role::findByName($role));
        $body = fn (string $role, array $permissions) => ['permissions' => $permissions, 'reason' => self::REASON, 'version' => $version($role)];

        $current = Role::findByName('subject_teacher')->permissions()->pluck('name')->all();
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])
            ->patch(route('identity.role-permissions.update', 'subject_teacher'), $body('subject_teacher', array_values(array_diff($current, ['planning.view']))))
            ->assertSessionHasNoErrors();
        $this->assertFalse(Role::findByName('subject_teacher')->hasPermissionTo('planning.view'));

        foreach (['admin', 'super_admin'] as $role) {
            $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])
                ->patch(route('identity.role-permissions.update', $role), $body($role, Role::findByName($role)->permissions()->pluck('name')->all()))
                ->assertSessionHasErrors();
        }
    }

    public function test_the_roles_screen_marks_admin_and_super_admin_not_editable_for_an_admin(): void
    {
        $response = $this->actingAs($this->staff('admin'))->get(route('identity.role-permissions.index'))->assertOk();

        $roles = collect($response->viewData('page')['props']['roles'])->mapWithKeys(fn (array $role) => [$role['name'] => $role['editable']]);

        $this->assertSame(false, $roles['admin']);
        $this->assertSame(false, $roles['super_admin']);
        $this->assertSame(true, $roles['head_of_primary']);
        $this->assertSame(true, $roles['subject_teacher']);
    }

    public function test_a_flagged_role_cannot_gain_a_permission_managers_may_not_hand_out(): void
    {
        $admin = $this->staff('admin');
        $current = Role::findByName('subject_teacher')->permissions()->pluck('name')->all();

        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])
            ->patch(route('identity.role-permissions.update', 'subject_teacher'), [
                'permissions' => [...$current, 'accounts.manage'],
                'reason' => self::REASON,
                'version' => app(EffectivePermissionService::class)->roleVersion(Role::findByName('subject_teacher')),
            ])->assertSessionHasErrors('managers_may_assign');
        $this->assertFalse(Role::findByName('subject_teacher')->hasPermissionTo('accounts.manage'));
    }

    // ── Throttle ──────────────────────────────────────────────────────────────

    public function test_role_writes_are_throttled_per_person(): void
    {
        $admin = $this->staff('admin');
        RateLimiter::clear('role-admin:'.$admin->id);

        foreach (range(1, 30) as $i) {
            $this->createRole($admin, ['label' => 'Throttle '.$i, 'reason' => 'x'])->assertSessionHasErrors('reason');
        }

        $this->createRole($admin, ['label' => 'Throttle 31'])->assertStatus(429);
        $this->createRole($this->staff('admin'), ['label' => 'Other admin'])->assertSessionHasNoErrors();
    }

    // ── The admin role keeps working on an existing database ──────────────────

    public function test_the_migration_gives_admin_roles_manage_once_and_changes_nothing_else(): void
    {
        $admin = Role::findByName('admin');
        $admin->revokePermissionTo('roles.manage');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $snapshot = fn () => DB::table('role_has_permissions')->where('role_id', '!=', $admin->id)->orderBy('role_id')->orderBy('permission_id')->get()->map(fn ($r) => (array) $r)->all();
        $before = $snapshot();
        $others = $admin->permissions()->count();

        $migration = require database_path('migrations/2027_01_06_000002_give_admin_roles_manage.php');
        $migration->up();
        $migration->up();

        $this->assertTrue(Role::findByName('admin')->hasPermissionTo('roles.manage'));
        $this->assertSame($others + 1, Role::findByName('admin')->permissions()->count());
        $this->assertSame($before, $snapshot());
        $this->assertSame(1, AuditEvent::where('action', 'role.permission_added_by_migration')->count());
    }

    public function test_every_role_level_maps_to_a_rank_below_deputies_or_equal_to_staff(): void
    {
        $this->assertSame(['staff' => 10, 'leader' => 30], CreateRoleAction::LEVEL_RANKS);
        $this->assertLessThan(app(RoleLadder::class)->rankOfRole('deputy_lower_secondary'), CreateRoleAction::LEVEL_RANKS['leader']);
    }
}
