<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\YearGroup;
use App\Modules\Identity\Actions\GrantPermissionAction;
use App\Modules\Identity\Actions\ResetUserPermissionsAction;
use App\Modules\Identity\Actions\RevokePermissionAction;
use App\Modules\Identity\Services\EffectivePermissionService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SectionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
