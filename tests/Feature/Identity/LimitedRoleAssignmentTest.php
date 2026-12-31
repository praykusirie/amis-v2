<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Modules\Core\Actions\AssignClassStaffAction;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\ClassStaff;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\YearGroup;
use App\Modules\Identity\Actions\AssignRoleAction;
use App\Modules\Identity\Services\EffectivePermissionService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SectionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class LimitedRoleAssignmentTest extends TestCase
{
    use RefreshDatabase;

    private const REASON = 'Covering Grade 3 duties this term';

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->seed(SectionSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    /** @param  string[]  $sections */
    private function staff(string $role, array $sections = ['primary'], bool $twoFactor = false): User
    {
        $factory = $twoFactor || in_array($role, ['super_admin', 'admin'], true)
            ? User::factory()->withConfirmedTwoFactor()
            : User::factory();
        $user = $factory->create();
        $user->assignRole($role);
        $user->sections()->sync(Section::whereIn('code', $sections)->pluck('id'));

        return $user;
    }

    private function version(User $target): string
    {
        return app(EffectivePermissionService::class)->userVersion($target->fresh());
    }

    private function assignRole(User $actor, User $target, string $role, ?string $version = null): TestResponse
    {
        return $this->actingAs($actor)->post(route('identity.user-roles.assign', $target), [
            'role' => $role,
            'reason' => self::REASON,
            'version' => $version ?? $this->version($target),
        ]);
    }

    private function removeRole(User $actor, User $target, string $role): TestResponse
    {
        return $this->actingAs($actor)->delete(route('identity.user-roles.remove', [$target, $role]), [
            'reason' => self::REASON,
            'version' => $this->version($target),
        ]);
    }

    /** @return string[] */
    private function rolesOf(User $user): array
    {
        return $user->fresh()->getRoleNames()->sort()->values()->all();
    }

    // ── Allowed ───────────────────────────────────────────────────────────────

    public function test_all_four_leader_roles_can_assign_and_remove_allowed_roles_within_sections(): void
    {
        $cases = [
            'head_of_primary' => 'primary',
            'head_of_secondary' => 'lower_secondary',
            'deputy_lower_secondary' => 'lower_secondary',
            'deputy_upper_secondary' => 'igcse',
        ];

        foreach ($cases as $leaderRole => $section) {
            $leader = $this->staff($leaderRole, [$section]);
            foreach (config('permissions_catalog.limited_assignable_roles') as $role) {
                $target = $this->staff('print_coordinator', [$section]);

                $this->assignRole($leader, $target, $role)->assertSessionHasNoErrors();
                $this->assertTrue($target->fresh()->hasRole($role), "{$leaderRole} assign {$role}");

                $this->removeRole($leader, $target, $role)->assertSessionHasNoErrors();
                $this->assertFalse($target->fresh()->hasRole($role), "{$leaderRole} remove {$role}");
                $this->assertSame([$section], $target->fresh()->sections->pluck('code')->all());
            }
        }
    }

    public function test_admin_can_assign_a_role_outside_the_limited_list(): void
    {
        $target = $this->staff('subject_teacher');

        $this->assignRole($this->staff('admin', []), $target, 'accountant')->assertSessionHasNoErrors();

        $this->assertTrue($target->fresh()->hasRole('accountant'));
    }

    // ── Adversarial (crafted requests) ────────────────────────────────────────

    public function test_adversarial_leaders_cannot_assign_any_disallowed_role(): void
    {
        $forbidden = array_diff(Role::pluck('name')->all(), config('permissions_catalog.limited_assignable_roles'));
        $this->assertCount(11, $forbidden);

        foreach (['head_of_primary' => 'primary', 'head_of_secondary' => 'igcse', 'deputy_lower_secondary' => 'lower_secondary', 'deputy_upper_secondary' => 'a_level'] as $leaderRole => $section) {
            $leader = $this->staff($leaderRole, [$section]);
            $target = $this->staff('subject_teacher', [$section]);

            foreach ($forbidden as $role) {
                $this->assignRole($leader, $target, $role)->assertForbidden();
                $this->assertSame(['subject_teacher'], $this->rolesOf($target), "{$leaderRole} assigned {$role}");
            }
        }
    }

    public function test_adversarial_head_cannot_target_sectionless_user(): void
    {
        $target = $this->staff('subject_teacher', []);

        $this->assignRole($this->staff('head_of_primary'), $target, 'homeroom_teacher')->assertForbidden();

        $this->assertSame(['subject_teacher'], $this->rolesOf($target));
    }

    public function test_adversarial_head_cannot_target_user_partly_outside_own_sections(): void
    {
        $target = $this->staff('subject_teacher', ['primary', 'lower_secondary']);
        $head = $this->staff('head_of_primary');

        $this->assignRole($head, $target, 'homeroom_teacher')->assertForbidden();
        $this->removeRole($head, $target, 'subject_teacher')->assertForbidden();

        $this->assertSame(['subject_teacher'], $this->rolesOf($target));
    }

    public function test_adversarial_sectionless_leader_can_do_nothing(): void
    {
        $target = $this->staff('subject_teacher');

        $this->assignRole($this->staff('head_of_primary', []), $target, 'homeroom_teacher')->assertForbidden();

        $this->assertSame(['subject_teacher'], $this->rolesOf($target));
    }

    public function test_adversarial_leader_cannot_change_own_roles(): void
    {
        $head = $this->staff('head_of_primary');

        $this->assignRole($head, $head, 'homeroom_teacher')->assertForbidden();

        $this->assertSame(['head_of_primary'], $this->rolesOf($head));
    }

    public function test_adversarial_non_leader_holder_cannot_change_own_roles(): void
    {
        // Only the self-change check stops this one: the actor is not a leader.
        $holder = $this->staff('subject_teacher', twoFactor: true);
        $holder->givePermissionTo('staff.roles.assign_limited');

        $this->assignRole($holder, $holder, 'homeroom_teacher')->assertForbidden();

        $this->assertSame(['subject_teacher'], $this->rolesOf($holder));
    }

    public function test_adversarial_leader_cannot_touch_admin_super_admin_or_another_leader(): void
    {
        // An allowed role and matching sections, so only the protected-target check refuses.
        $deputy = $this->staff('deputy_lower_secondary', ['lower_secondary']);

        foreach (['admin', 'super_admin', 'head_of_primary', 'head_of_secondary', 'deputy_lower_secondary', 'deputy_upper_secondary'] as $protected) {
            $target = $this->staff($protected, ['lower_secondary']);
            $target->assignRole('subject_teacher');

            $this->assignRole($deputy, $target, 'homeroom_teacher')->assertForbidden();
            $this->removeRole($deputy, $target, 'subject_teacher')->assertForbidden();

            $this->assertSame(collect([$protected, 'subject_teacher'])->sort()->values()->all(), $this->rolesOf($target));
        }
    }

    public function test_adversarial_deputy_cannot_remove_a_heads_leader_role(): void
    {
        $head = $this->staff('head_of_secondary', ['lower_secondary']);

        $this->removeRole($this->staff('deputy_lower_secondary', ['lower_secondary']), $head, 'head_of_secondary')
            ->assertForbidden();

        $this->assertSame(['head_of_secondary'], $this->rolesOf($head));
    }

    public function test_adversarial_user_without_the_permission_cannot_assign_roles(): void
    {
        $target = $this->staff('subject_teacher');

        $this->assignRole($this->staff('homeroom_teacher'), $target, 'assistant_teacher')->assertForbidden();

        $this->assertSame(['subject_teacher'], $this->rolesOf($target));
    }

    public function test_adversarial_two_tabs_second_submit_is_a_conflict(): void
    {
        $head = $this->staff('head_of_primary');
        $target = $this->staff('subject_teacher');
        $openedByBothTabs = $this->version($target);

        $this->assignRole($head, $target, 'homeroom_teacher', $openedByBothTabs)->assertSessionHasNoErrors();
        $this->assignRole($head, $target, 'assistant_teacher', $openedByBothTabs)->assertSessionHasErrors('version');

        $this->assertFalse($target->fresh()->hasRole('assistant_teacher'));
    }

    public function test_adversarial_deactivated_leader_with_valid_session_changes_nothing(): void
    {
        $head = $this->staff('head_of_primary');
        $target = $this->staff('subject_teacher');
        $head->forceFill(['is_active' => false])->save();

        $this->assignRole($head, $target, 'homeroom_teacher')->assertRedirect(route('login'));

        $this->assertSame(['subject_teacher'], $this->rolesOf($target));
    }

    public function test_last_super_admin_cannot_remove_own_super_admin_role(): void
    {
        $only = $this->staff('super_admin', []);
        $this->withSession(['auth.password_confirmed_at' => time()]);

        $this->removeRole($only, $only, 'super_admin')->assertSessionHasErrors();
        $this->assertTrue($only->fresh()->hasRole('super_admin'));

        // A deactivated super_admin does not count: the rule is the last *active* one.
        $this->staff('super_admin', [])->forceFill(['is_active' => false])->save();
        $this->removeRole($only, $only, 'super_admin')->assertSessionHasErrors();
        $this->assertTrue($only->fresh()->hasRole('super_admin'));

        $this->staff('super_admin', []);
        $this->removeRole($only, $only, 'super_admin')->assertSessionHasNoErrors();
        $this->assertFalse($only->fresh()->hasRole('super_admin'));
    }

    public function test_removing_a_super_admin_role_requires_password_confirmation(): void
    {
        $actor = $this->staff('super_admin', []);
        $other = $this->staff('super_admin', []);

        $this->removeRole($actor, $other, 'super_admin')->assertRedirect(route('password.confirm'));

        $this->assertTrue($other->fresh()->hasRole('super_admin'));
    }

    public function test_a_granted_assign_limited_permission_does_not_widen_the_limited_rules(): void
    {
        $holder = $this->staff('subject_teacher', twoFactor: true);
        $holder->givePermissionTo('staff.roles.assign_limited');
        $outside = $this->staff('subject_teacher', ['igcse']);
        $leader = $this->staff('head_of_primary');
        $inside = $this->staff('subject_teacher');

        $this->assignRole($holder, $outside, 'homeroom_teacher')->assertForbidden();
        $this->assignRole($holder, $leader, 'homeroom_teacher')->assertForbidden();
        $this->assignRole($holder, $inside, 'accountant')->assertForbidden();
        $this->assignRole($holder, $inside, 'homeroom_teacher')->assertSessionHasNoErrors();
    }

    public function test_a_granted_staff_manage_permission_does_not_give_full_role_assignment(): void
    {
        $holder = $this->staff('subject_teacher', twoFactor: true);
        $holder->givePermissionTo('staff.manage');
        $target = $this->staff('subject_teacher');

        $this->assignRole($holder, $target, 'accountant')->assertForbidden();

        $this->assertSame(['subject_teacher'], $this->rolesOf($target));
    }

    public function test_role_assign_and_remove_require_a_reason(): void
    {
        $head = $this->staff('head_of_primary');
        $target = $this->staff('subject_teacher');

        foreach ([null, 'too short'] as $reason) {
            $body = ['reason' => $reason, 'version' => $this->version($target)];

            $this->actingAs($head)->post(route('identity.user-roles.assign', $target), [...$body, 'role' => 'homeroom_teacher'])
                ->assertSessionHasErrors('reason');
            $this->actingAs($head)->delete(route('identity.user-roles.remove', [$target, 'subject_teacher']), $body)
                ->assertSessionHasErrors('reason');
        }

        $this->assertSame(['subject_teacher'], $this->rolesOf($target));
    }

    // ── Action level ──────────────────────────────────────────────────────────

    public function test_action_refuses_out_of_section_target_without_the_http_layer(): void
    {
        $this->expectException(AuthorizationException::class);

        (new AssignRoleAction)->execute(
            $this->staff('head_of_primary'),
            $this->staff('subject_teacher', ['igcse']),
            'homeroom_teacher',
        );
    }

    public function test_action_refuses_a_deactivated_actor(): void
    {
        $head = $this->staff('head_of_primary');
        $head->forceFill(['is_active' => false])->save();

        $this->expectException(AuthorizationException::class);

        (new AssignRoleAction)->execute($head, $this->staff('subject_teacher'), 'homeroom_teacher');
    }

    public function test_action_still_works_without_a_reason_for_staff_creation_and_import(): void
    {
        $target = $this->staff('subject_teacher');

        (new AssignRoleAction)->execute($this->staff('admin', []), $target, 'accountant');

        $event = AuditEvent::where('action', 'role.assigned')->where('entity_id', (string) $target->id)->sole();
        $this->assertArrayNotHasKey('reason', $event->after_json);
    }

    // ── Audit ─────────────────────────────────────────────────────────────────

    public function test_role_change_logs_full_audit_details(): void
    {
        $head = $this->staff('head_of_primary');
        $target = $this->staff('subject_teacher');

        $this->withServerVariables(['REMOTE_ADDR' => '10.20.30.40', 'HTTP_USER_AGENT' => 'AMIS-Test-Browser/1.0']);
        $this->assignRole($head, $target, 'assistant_teacher')->assertSessionHasNoErrors();

        $event = AuditEvent::where('action', 'role.assigned')->where('entity_id', (string) $target->id)->sole();
        $this->assertSame($head->id, $event->actor_id);
        $this->assertSame($head->name, $event->actor_name);
        $this->assertSame('10.20.30.40', $event->ip_address);
        $this->assertSame('AMIS-Test-Browser/1.0', $event->user_agent);
        $this->assertNotNull($event->created_at);
        $this->assertSame(['subject_teacher'], $event->before_json['roles']);
        $this->assertEqualsCanonicalizing(['subject_teacher', 'assistant_teacher'], $event->after_json['roles']);
        $this->assertSame('assistant_teacher', $event->after_json['role_added']);
        $this->assertSame($target->name, $event->after_json['target_name']);
        $this->assertSame(['head_of_primary'], $event->after_json['actor_roles']);
        $this->assertSame(self::REASON, $event->after_json['reason']);
    }

    private function auditEvent(): AuditEvent
    {
        return AuditEvent::create([
            'actor_name' => 'system',
            'action' => 'test.event',
            'entity_type' => User::class,
            'entity_id' => '1',
            'created_at' => now(),
        ]);
    }

    public function test_audit_event_update_is_blocked(): void
    {
        $event = $this->auditEvent();

        $this->expectException(\LogicException::class);

        $event->update(['actor_name' => 'tampered']);
    }

    public function test_audit_event_delete_is_blocked(): void
    {
        $event = $this->auditEvent();

        $this->expectException(\LogicException::class);

        $event->delete();
    }

    public function test_staff_show_displays_access_history_for_authorized_actors(): void
    {
        $target = $this->staff('subject_teacher');
        $this->assignRole($this->staff('head_of_primary'), $target, 'assistant_teacher');

        $this->actingAs($this->staff('admin', []))
            ->get(route('staff.show', $target))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('staff/show')
                ->has('accessHistory', 1)
                ->where('accessHistory.0.reason', self::REASON)
            );
    }

    // ── Class staff screen (adds a Spatie role as a side effect) ──────────────

    private function primaryClass(): SchoolClass
    {
        $yearGroup = YearGroup::factory()->create(['section_id' => Section::where('code', 'primary')->value('id')]);

        return SchoolClass::factory()->create(['year_group_id' => $yearGroup->id]);
    }

    public function test_class_staff_cannot_give_a_role_to_a_target_outside_the_limited_rules(): void
    {
        $head = $this->staff('head_of_primary');
        $class = $this->primaryClass();
        $targets = [
            'sectionless' => $this->staff('subject_teacher', []),
            'partly outside' => $this->staff('subject_teacher', ['primary', 'igcse']),
            'leader' => $this->staff('deputy_lower_secondary', ['lower_secondary']),
            'admin' => $this->staff('admin'),
            'self' => $head,
        ];

        foreach ($targets as $case => $target) {
            $before = $this->rolesOf($target);

            try {
                (new AssignClassStaffAction)->execute($head, $class, $target, 'assistant');
                $this->fail("class staff gave a role: {$case}");
            } catch (AuthorizationException) {
                $this->assertSame($before, $this->rolesOf($target), $case);
            }
        }

        $this->assertSame(0, ClassStaff::count());
    }

    public function test_class_staff_never_gives_a_role_the_actor_could_not_assign_directly(): void
    {
        // Holds homeroom.assign, so may fill class-staff slots, but may not assign roles.
        $actor = $this->staff('subject_teacher');
        $actor->givePermissionTo('homeroom.assign');
        $target = $this->staff('subject_teacher');

        $this->assignRole($actor, $target, 'assistant_teacher')->assertForbidden();

        try {
            (new AssignClassStaffAction)->execute($actor, $this->primaryClass(), $target, 'assistant');
            $this->fail('class staff gave a role the actor cannot assign');
        } catch (AuthorizationException) {
            $this->assertSame(['subject_teacher'], $this->rolesOf($target));
            $this->assertSame(0, ClassStaff::count());
        }
    }

    public function test_class_staff_gives_the_role_to_an_in_section_teacher(): void
    {
        $target = $this->staff('subject_teacher');

        (new AssignClassStaffAction)->execute($this->staff('head_of_primary'), $this->primaryClass(), $target, 'assistant');

        $this->assertTrue($target->fresh()->hasRole('assistant_teacher'));
    }

    public function test_class_staff_without_a_role_change_is_not_restricted_by_the_limited_rules(): void
    {
        $target = $this->staff('assistant_teacher', ['primary', 'igcse']);

        (new AssignClassStaffAction)->execute($this->staff('head_of_primary'), $this->primaryClass(), $target, 'assistant');

        $this->assertSame(['assistant_teacher'], $this->rolesOf($target));
        $this->assertSame(1, ClassStaff::count());
    }
}
