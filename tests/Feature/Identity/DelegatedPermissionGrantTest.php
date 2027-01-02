<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\Section;
use App\Modules\Identity\Actions\GrantPermissionAction;
use App\Modules\Identity\Actions\RevokePermissionAction;
use App\Modules\Identity\Models\RoleSetting;
use App\Modules\Identity\Services\EffectivePermissionService;
use App\Modules\Identity\Services\RoleLadder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SectionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** Delegated roles P3: heads and deputies give and take away extra permissions for staff below them, in their own sections only. */
class DelegatedPermissionGrantTest extends TestCase
{
    use RefreshDatabase;

    /** Held by heads and deputies, not by a homeroom teacher, not sensitive, not pinned. */
    private const HELD = 'guardians.manage';

    private const REASON = 'Covering the front desk this term';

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

    /** @return array<string, string> */
    private function body(User $target, string $permission): array
    {
        return [
            'permission' => $permission,
            'reason' => self::REASON,
            'version' => app(EffectivePermissionService::class)->userVersion($target->fresh()),
        ];
    }

    private function grant(User $actor, User $target, string $permission): TestResponse
    {
        return $this->actingAs($actor)->post(route('identity.user-permissions.grant', $target), $this->body($target, $permission));
    }

    private function revoke(User $actor, User $target, string $permission): TestResponse
    {
        return $this->actingAs($actor)->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('identity.user-permissions.revoke', $target), $this->body($target, $permission));
    }

    private function reset(User $actor, User $target): TestResponse
    {
        return $this->actingAs($actor)->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('identity.user-permissions.reset', $target), ['reason' => self::REASON, 'version' => app(EffectivePermissionService::class)->userVersion($target->fresh())]);
    }

    private function holds(User $user, string $permission): bool
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh()->can($permission);
    }

    public function test_a_head_gives_a_permission_they_hold_to_a_teacher_in_their_own_section(): void
    {
        $head = $this->staff('head_of_primary');
        $teacher = $this->staff('homeroom_teacher');
        $this->assertFalse($this->holds($teacher, self::HELD));

        $this->grant($head, $teacher, self::HELD)->assertSessionHasNoErrors()->assertRedirect();

        $this->assertTrue($this->holds($teacher, self::HELD));
        $event = AuditEvent::where('action', 'permission.granted')->latest('id')->firstOrFail();
        $this->assertSame(self::HELD, $event->after_json['permission']);
        $this->assertSame(['head_of_primary'], $event->after_json['actor_roles']);
    }

    public function test_a_deputy_can_do_the_same_for_a_teacher_in_their_section(): void
    {
        $deputy = $this->staff('deputy_lower_secondary', ['lower_secondary']);
        $teacher = $this->staff('subject_teacher', ['lower_secondary']);

        $this->grant($deputy, $teacher, self::HELD)->assertSessionHasNoErrors();

        $this->assertTrue($this->holds($teacher, self::HELD));
    }

    public function test_a_head_cannot_give_a_permission_they_do_not_hold(): void
    {
        $head = $this->staff('head_of_primary');
        $teacher = $this->staff('homeroom_teacher');
        $this->assertFalse($head->can('terms.manage'));

        $this->grant($head, $teacher, 'terms.manage')->assertSessionHasErrors('permission');

        $this->assertFalse($this->holds($teacher, 'terms.manage'));
    }

    public function test_a_head_cannot_give_sensitive_or_pinned_permissions_even_ones_they_hold(): void
    {
        $head = $this->staff('head_of_primary');
        $teacher = $this->staff('homeroom_teacher');
        $this->assertTrue($head->can('students.leave.approve'));

        foreach (['students.leave.approve', 'staff.roles.assign_limited', 'staff.permissions.grant_below', 'roles.manage', 'permissions.user.manage', 'trash.purge'] as $permission) {
            // Sensitive and pinned grants ask for the password first; once confirmed, the rule itself refuses.
            $this->actingAs($head)->withSession(['auth.password_confirmed_at' => time()])
                ->post(route('identity.user-permissions.grant', $teacher), $this->body($teacher, $permission))
                ->assertSessionHasErrors('permission');
            $this->assertFalse($this->holds($teacher, $permission), $permission);
        }
    }

    public function test_a_head_cannot_change_a_person_in_another_section_or_with_no_section(): void
    {
        $head = $this->staff('head_of_primary');
        $secondary = $this->staff('subject_teacher', ['lower_secondary']);
        $both = $this->staff('subject_teacher', ['primary', 'lower_secondary']);
        $none = $this->staff('subject_teacher', []);

        foreach ([$secondary, $both, $none] as $target) {
            $this->grant($head, $target, self::HELD)->assertForbidden();
            $this->revoke($head, $target, 'students.view')->assertForbidden();
            $this->reset($head, $target)->assertForbidden();
            $this->assertFalse($this->holds($target, self::HELD));
        }
    }

    public function test_a_head_cannot_change_a_person_at_their_own_level_or_above_or_themselves(): void
    {
        $head = $this->staff('head_of_primary');

        foreach ([$this->staff('head_of_secondary', ['primary']), $this->staff('deputy_lower_secondary', ['primary']), $this->staff('admin', ['primary']), $head] as $target) {
            $this->grant($head, $target, self::HELD)->assertForbidden();
        }
    }

    public function test_a_custom_leader_with_the_permission_cannot_change_someone_at_the_same_level(): void
    {
        $role = Role::create(['name' => 'library_lead']);
        $role->syncPermissions(['staff.permissions.grant_below', self::HELD]);
        RoleSetting::factory()->create(['role_id' => $role->id, 'label' => 'Library lead', 'label_key' => 'library_lead', 'rank' => 30, 'managers_may_assign' => false]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $lead = $this->staff('library_lead');
        $peer = $this->staff('library_lead');
        $below = $this->staff('subject_teacher');

        $this->grant($lead, $peer, 'students.photo')->assertForbidden();
        $this->grant($lead, $below, self::HELD)->assertSessionHasNoErrors();
        $this->assertTrue($this->holds($below, self::HELD));
    }

    public function test_the_ladder_itself_refuses_a_person_acting_on_themselves(): void
    {
        $head = $this->staff('head_of_primary');

        $this->assertFalse(app(RoleLadder::class)->mayManagePerson($head, $head));
        $this->assertTrue(app(RoleLadder::class)->mayManagePerson($head, $this->staff('subject_teacher')));
    }

    public function test_a_deputy_cannot_change_a_head(): void
    {
        $deputy = $this->staff('deputy_lower_secondary', ['lower_secondary']);
        $head = $this->staff('head_of_secondary', ['lower_secondary']);

        $this->grant($deputy, $head, self::HELD)->assertForbidden();
    }

    public function test_a_teacher_and_a_receptionist_cannot_use_the_routes(): void
    {
        $target = $this->staff('subject_teacher');

        foreach (['homeroom_teacher', 'admission_officer', 'accountant'] as $role) {
            $this->grant($this->staff($role), $target, 'students.view')->assertForbidden();
        }
    }

    public function test_the_permission_is_held_by_heads_deputies_and_admin_only(): void
    {
        $holders = Role::query()->whereHas('permissions', fn ($q) => $q->where('name', 'staff.permissions.grant_below'))->pluck('name')->sort()->values()->all();

        $this->assertSame(['admin', 'deputy_lower_secondary', 'deputy_upper_secondary', 'head_of_primary', 'head_of_secondary', 'super_admin'], $holders);
    }

    public function test_a_head_sees_the_access_panel_data_for_a_teacher_in_their_section_and_nothing_for_another_section(): void
    {
        $head = $this->staff('head_of_primary');
        $teacher = $this->staff('homeroom_teacher');
        $other = $this->staff('subject_teacher', ['lower_secondary']);

        $this->actingAs($head)->get(route('staff.show', $teacher))->assertOk()->assertInertia(fn ($page) => $page
            ->where('limited', true)
            ->where('canManageUserPermissions', true)
            ->where('permissionRefusals.grant', fn ($grant) => collect($grant)->get('roles.manage') === 'Only a super admin may give this permission.'
                && collect($grant)->get('terms.manage') === 'You cannot give a permission you do not hold.'
                && ! collect($grant)->has('guardians.manage'))
            ->has('userPermissionSources'));

        $this->actingAs($head)->get(route('staff.show', $other))->assertForbidden();
    }

    public function test_a_person_with_only_the_old_per_person_permission_still_works_as_before(): void
    {
        $admin = $this->staff('admin');
        $teacher = $this->staff('homeroom_teacher', ['lower_secondary']);

        $this->grant($admin, $teacher, self::HELD)->assertSessionHasNoErrors();

        $this->assertTrue($this->holds($teacher, self::HELD));
    }

    public function test_a_head_takes_away_a_permission_even_one_they_do_not_hold(): void
    {
        $head = $this->staff('head_of_primary');
        $teacher = $this->staff('homeroom_teacher');
        $this->assertTrue($teacher->can('students.leave.request'));
        $this->assertFalse($head->can('students.leave.request'));

        $this->revoke($head, $teacher, 'students.leave.request')->assertSessionHasNoErrors();

        $this->assertFalse($this->holds($teacher, 'students.leave.request'));
    }

    public function test_a_head_cannot_take_away_a_pinned_or_sensitive_permission(): void
    {
        $head = $this->staff('head_of_primary');
        $target = $this->staff('homeroom_teacher');
        (new GrantPermissionAction)->execute($this->staff('super_admin'), $target, 'students.leave.approve', self::REASON);

        $this->revoke($head, $target, 'students.leave.approve')->assertSessionHasErrors('permission');

        $this->assertTrue($this->holds($target, 'students.leave.approve'));
    }

    public function test_a_head_resets_a_person_but_cannot_hand_back_what_they_do_not_hold(): void
    {
        $admin = $this->staff('admin');
        $head = $this->staff('head_of_primary');
        $teacher = $this->staff('homeroom_teacher');
        (new RevokePermissionAction)->execute($admin, $teacher, 'students.leave.request', self::REASON);

        $this->reset($head, $teacher)->assertSessionHasErrors('permission');
        $this->assertFalse($this->holds($teacher, 'students.leave.request'));

        (new GrantPermissionAction)->execute($admin, $teacher, self::HELD, self::REASON);
        (new GrantPermissionAction)->execute($admin, $teacher, 'students.leave.request', self::REASON);
        $other = $this->staff('homeroom_teacher');
        (new GrantPermissionAction)->execute($admin, $other, self::HELD, self::REASON);

        $this->reset($head, $other)->assertSessionHasNoErrors();
        $this->assertFalse($this->holds($other, self::HELD));
    }

    public function test_a_head_gets_no_panel_data_or_change_rights_for_a_deputy_even_in_their_own_section(): void
    {
        $head = $this->staff('head_of_secondary');
        $deputy = $this->staff('deputy_lower_secondary');

        $this->actingAs($head)->get(route('staff.show', $deputy))->assertOk()->assertInertia(fn ($page) => $page
            ->where('canManageUserPermissions', false)
            ->missing('userPermissionSources')
            ->missing('permissionRefusals'));
        $this->grant($head, $deputy, self::HELD)->assertForbidden();
    }

    public function test_a_leader_is_told_why_there_is_no_panel_for_a_head_or_deputy_and_nobody_else_gets_the_note(): void
    {
        $head = $this->staff('head_of_secondary');
        $deputy = $this->staff('deputy_lower_secondary');
        $teacher = $this->staff('homeroom_teacher');

        $this->actingAs($head)->get(route('staff.show', $deputy))->assertInertia(fn ($page) => $page
            ->where('permissionPanelNote', "Only an admin changes a deputy's extra permissions."));
        $this->actingAs($this->staff('deputy_upper_secondary'))->get(route('staff.show', $this->staff('head_of_secondary')))->assertInertia(fn ($page) => $page
            ->where('permissionPanelNote', "Only an admin changes a head's extra permissions."));
        $this->actingAs($head)->get(route('staff.show', $teacher))->assertInertia(fn ($page) => $page->where('permissionPanelNote', null));
        $this->actingAs($this->staff('admin'))->get(route('staff.show', $deputy))->assertInertia(fn ($page) => $page->where('permissionPanelNote', null));
        $this->actingAs($this->staff('subject_teacher'))->get(route('staff.show', $deputy))->assertForbidden();
    }

    public function test_the_note_is_not_shown_on_your_own_profile_or_to_a_leader_who_lost_the_permission(): void
    {
        $head = $this->staff('head_of_secondary');
        $this->actingAs($head)->get(route('staff.show', $head))->assertInertia(fn ($page) => $page->where('permissionPanelNote', null));

        Role::findByName('head_of_secondary')->revokePermissionTo('staff.permissions.grant_below');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $deputy = $this->staff('deputy_lower_secondary');

        $this->actingAs($this->staff('head_of_secondary'))->get(route('staff.show', $deputy))->assertInertia(fn ($page) => $page->where('permissionPanelNote', null));
    }

    public function test_a_stale_form_is_refused_and_nothing_changes(): void
    {
        $head = $this->staff('head_of_primary');
        $teacher = $this->staff('homeroom_teacher');
        $body = $this->body($teacher, self::HELD);
        (new GrantPermissionAction)->execute($this->staff('admin'), $teacher, 'students.photo', self::REASON);

        $this->actingAs($head)->post(route('identity.user-permissions.grant', $teacher), $body)->assertSessionHasErrors();

        $this->assertFalse($this->holds($teacher, self::HELD));
    }

    public function test_a_head_who_lost_the_permission_a_moment_ago_is_refused(): void
    {
        $head = $this->staff('head_of_primary');
        $teacher = $this->staff('homeroom_teacher');
        Role::findByName('head_of_primary')->revokePermissionTo('staff.permissions.grant_below');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->grant($head, $teacher, self::HELD)->assertForbidden();
    }

    public function test_changes_are_limited_to_twenty_a_minute_per_person(): void
    {
        $head = $this->staff('head_of_primary');
        $teacher = $this->staff('homeroom_teacher');
        RateLimiter::clear('role-delegate:'.$head->id);

        for ($i = 0; $i < 20; $i++) {
            $this->grant($head, $teacher, 'terms.manage');
        }

        $this->grant($head, $teacher, self::HELD)->assertStatus(429);
        $this->assertFalse($this->holds($teacher, self::HELD));
    }

    public function test_the_migration_gives_the_permission_to_existing_roles_once_and_changes_nothing_else(): void
    {
        $roles = ['admin', 'head_of_primary', 'head_of_secondary', 'deputy_lower_secondary', 'deputy_upper_secondary'];
        foreach ($roles as $name) {
            Role::findByName($name)->revokePermissionTo('staff.permissions.grant_below');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $ids = Role::whereIn('name', $roles)->pluck('id');
        $snapshot = fn () => DB::table('role_has_permissions')->whereNotIn('role_id', $ids)->orderBy('role_id')->orderBy('permission_id')->get()->map(fn ($r) => (array) $r)->all();
        $before = $snapshot();
        $counts = Role::whereIn('name', $roles)->withCount('permissions')->pluck('permissions_count', 'name')->all();

        $migration = require database_path('migrations/2027_01_06_000003_give_managers_grant_below.php');
        $migration->up();
        $migration->up();

        foreach ($roles as $name) {
            $this->assertTrue(Role::findByName($name)->hasPermissionTo('staff.permissions.grant_below'), $name);
            $this->assertSame($counts[$name] + 1, Role::findByName($name)->permissions()->count(), $name);
        }
        $this->assertSame($before, $snapshot());
        $this->assertSame(5, AuditEvent::where('action', 'role.permission_added_by_migration')->count());
    }
}
