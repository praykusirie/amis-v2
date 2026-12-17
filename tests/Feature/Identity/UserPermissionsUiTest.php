<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Modules\Core\Models\Section;
use App\Modules\Identity\Models\UserPermissionRevoke;
use App\Modules\Identity\Services\EffectivePermissionService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SectionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class UserPermissionsUiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->seed(SectionSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function confirmedSession(): array
    {
        return ['auth.password_confirmed_at' => time()];
    }

    private function version(User $user): string
    {
        return app(EffectivePermissionService::class)->userVersion($user->fresh());
    }

    public function test_admin_can_view_user_permissions_on_staff_show(): void
    {
        $admin = User::factory()->withConfirmedTwoFactor()->create();
        $admin->assignRole('admin');

        $teacher = User::factory()->create();
        $teacher->assignRole('homeroom_teacher');

        $response = $this->actingAs($admin)->get(route('staff.show', $teacher));

        $response->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('staff/show')
                ->has('permissionCatalog')
                ->has('permissionDescriptions', 70)
                ->has('viewerIsSuperAdmin')
                ->has('viewerIsAdmin')
                ->has('pinnedPermissions')
                ->has('userPermissionSources')
                ->has('permissionVersion')
                ->where('canManageUserPermissions', true)
            );
    }

    public function test_non_admin_cannot_grant_revoke_or_reset_user_permissions(): void
    {
        $teacher = User::factory()->create();
        $teacher->assignRole('homeroom_teacher');

        foreach (['head_of_primary', 'deputy_lower_secondary', 'subject_teacher', 'parent'] as $role) {
            $actor = User::factory()->create();
            $actor->assignRole($role);

            $this->actingAs($actor)
                ->post(route('identity.user-permissions.grant', $teacher), [
                    'permission' => 'students.delete',
                    'version' => $this->version($teacher),
                ])
                ->assertStatus(403);

            $this->actingAs($actor)
                ->withSession($this->confirmedSession())
                ->post(route('identity.user-permissions.revoke', $teacher), [
                    'permission' => 'results.save',
                    'reason' => 'Unauthorized revoke attempt',
                    'version' => $this->version($teacher),
                ])
                ->assertStatus(403);

            $this->actingAs($actor)
                ->withSession($this->confirmedSession())
                ->post(route('identity.user-permissions.reset', $teacher), [
                    'reason' => 'Unauthorized reset attempt',
                    'version' => $this->version($teacher),
                ])
                ->assertStatus(403);
        }
    }

    public function test_ordinary_grant_works_without_reason_and_resets_cache(): void
    {
        $admin = User::factory()->withConfirmedTwoFactor()->create();
        $admin->assignRole('admin');

        $teacher = User::factory()->create();
        $teacher->assignRole('subject_teacher');

        $this->assertFalse(Gate::forUser($teacher)->allows('students.photo'));

        $response = $this->actingAs($admin)
            ->post(route('identity.user-permissions.grant', $teacher), [
                'permission' => 'students.photo',
                'version' => $this->version($teacher),
            ]);

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();
        $this->assertTrue(Gate::forUser($teacher->fresh())->allows('students.photo'));

        $this->assertDatabaseHas('audit_events', [
            'actor_id' => $admin->id,
            'action' => 'permission.granted',
            'entity_id' => (string) $teacher->id,
        ]);
    }

    public function test_sensitive_grant_requires_password_confirmation_and_reason(): void
    {
        $admin = User::factory()->withConfirmedTwoFactor()->create();
        $admin->assignRole('admin');

        $teacher = User::factory()->create();
        $teacher->assignRole('homeroom_teacher');

        // Missing password confirmation redirects to password.confirm
        $this->actingAs($admin)
            ->post(route('identity.user-permissions.grant', $teacher), [
                'permission' => 'sections.manage',
                'reason' => 'Granting sensitive permission with reason',
                'version' => $this->version($teacher),
            ])
            ->assertRedirect(route('password.confirm'));

        // Missing reason fails validation even with password confirmed
        $this->actingAs($admin)
            ->withSession($this->confirmedSession())
            ->post(route('identity.user-permissions.grant', $teacher), [
                'permission' => 'sections.manage',
                'reason' => 'short',
                'version' => $this->version($teacher),
            ])
            ->assertSessionHasErrors('reason');

        // Valid password confirmation + reason succeeds
        $this->actingAs($admin)
            ->withSession($this->confirmedSession())
            ->post(route('identity.user-permissions.grant', $teacher), [
                'permission' => 'sections.manage',
                'reason' => 'Approved temporary sections management',
                'version' => $this->version($teacher),
            ])
            ->assertSessionHasNoErrors();

        $this->assertTrue(Gate::forUser($teacher->fresh())->allows('sections.manage'));
    }

    public function test_granting_settings_manage_needs_a_password_and_reason_and_holders_keep_it(): void
    {
        $admin = User::factory()->withConfirmedTwoFactor()->create();
        $admin->assignRole('admin');
        $teacher = User::factory()->create();
        $teacher->assignRole('homeroom_teacher');
        $head = User::factory()->create();
        $head->assignRole('head_of_primary');

        $grant = fn (string $reason, array $session) => $this->actingAs($admin)->withSession($session)
            ->post(route('identity.user-permissions.grant', $teacher), [
                'permission' => 'settings.manage', 'reason' => $reason, 'version' => $this->version($teacher),
            ]);

        $grant('Runs the assessment setup this term', [])->assertRedirect(route('password.confirm'));
        $grant('', $this->confirmedSession())->assertSessionHasErrors('reason');
        $this->assertFalse(Gate::forUser($teacher->fresh())->allows('settings.manage'));

        $grant('Runs the assessment setup this term', $this->confirmedSession())->assertSessionHasNoErrors();
        $this->assertTrue(Gate::forUser($teacher->fresh())->allows('settings.manage'));
        $this->assertTrue(Gate::forUser($head)->allows('settings.manage'));
    }

    public function test_adversarial_admin_cannot_grant_pinned_permission(): void
    {
        $admin = User::factory()->withConfirmedTwoFactor()->create();
        $admin->assignRole('admin');

        $teacher = User::factory()->create();
        $teacher->assignRole('homeroom_teacher');

        // Adversarial: admin grants pinned permission (e.g. roles.manage / permissions.user.manage / trash.purge / sms.manage)
        foreach (['trash.purge', 'sms.manage', 'roles.manage', 'permissions.user.manage'] as $pinned) {
            $this->actingAs($admin)
                ->withSession($this->confirmedSession())
                ->post(route('identity.user-permissions.grant', $teacher), [
                    'permission' => $pinned,
                    'reason' => 'Adversarial attempt to grant pinned permission',
                    'version' => $this->version($teacher),
                ])
                ->assertSessionHasErrors();
        }

    }

    public function test_adversarial_admin_cannot_edit_own_grants(): void
    {
        $admin = User::factory()->withConfirmedTwoFactor()->create();
        $admin->assignRole('admin');

        $this->actingAs($admin)
            ->withSession($this->confirmedSession())
            ->post(route('identity.user-permissions.grant', $admin), [
                'permission' => 'students.view',
                'reason' => 'Adversarial self-grant attempt',
                'version' => $this->version($admin),
            ])
            ->assertStatus(403);
    }

    public function test_adversarial_revoke_without_password_confirmation_is_refused(): void
    {
        $superAdmin = User::factory()->withConfirmedTwoFactor()->create();
        $superAdmin->assignRole('super_admin');

        $teacher = User::factory()->create();
        $teacher->assignRole('homeroom_teacher');

        // Skips password confirmation
        $this->actingAs($superAdmin)
            ->post(route('identity.user-permissions.revoke', $teacher), [
                'permission' => 'results.save',
                'reason' => 'Valid reason with ten plus chars',
                'version' => $this->version($teacher),
            ])
            ->assertRedirect(route('password.confirm'));

        $this->assertTrue(Gate::forUser($teacher->fresh())->allows('results.save'));

        $this->actingAs($superAdmin)
            ->withSession($this->confirmedSession())
            ->post(route('identity.user-permissions.revoke', $teacher), [
                'permission' => 'results.save',
                'reason' => 'Temporary restriction during review',
                'version' => $this->version($teacher),
            ])
            ->assertSessionHasNoErrors();

        $this->assertFalse(Gate::forUser($teacher->fresh())->allows('results.save'));

    }

    public function test_last_super_admin_cannot_have_a_permission_revoked(): void
    {
        $superAdmin = User::factory()->withConfirmedTwoFactor()->create();
        $superAdmin->assignRole('super_admin');

        $this->actingAs($superAdmin)
            ->withSession($this->confirmedSession())
            ->post(route('identity.user-permissions.revoke', $superAdmin), [
                'permission' => 'roles.manage',
                'reason' => 'Attempt to revoke last super_admin',
                'version' => $this->version($superAdmin),
            ])
            ->assertSessionHasErrors();
    }

    public function test_reset_to_defaults_clears_grants_and_revokes_and_preserves_sections(): void
    {
        $admin = User::factory()->withConfirmedTwoFactor()->create();
        $admin->assignRole('admin');

        $primary = Section::where('code', 'primary')->firstOrFail();
        $teacher = User::factory()->create();
        $teacher->assignRole('homeroom_teacher');
        $teacher->sections()->sync([$primary->id]);
        $teacher->givePermissionTo('students.delete');

        UserPermissionRevoke::create([
            'user_id' => $teacher->id,
            'permission_id' => Permission::findByName('results.save')->id,
            'revoked_by' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->withSession($this->confirmedSession())
            ->post(route('identity.user-permissions.reset', $teacher), [
                'reason' => 'Reset teacher back to role defaults',
                'version' => $this->version($teacher),
            ])
            ->assertSessionHasNoErrors();

        $fresh = $teacher->fresh();
        $this->assertFalse(Gate::forUser($fresh)->allows('students.delete'));
        $this->assertTrue(Gate::forUser($fresh)->allows('results.save'));
        $this->assertSame([$primary->id], $fresh->sections->pluck('id')->all());

        $this->assertDatabaseHas('audit_events', [
            'actor_id' => $admin->id,
            'action' => 'permission.reset_to_defaults',
            'entity_id' => (string) $teacher->id,
        ]);
    }

    public function test_adversarial_two_tabs_second_submit_is_a_conflict(): void
    {
        $admin = User::factory()->withConfirmedTwoFactor()->create();
        $admin->assignRole('admin');
        $teacher = User::factory()->create();
        $teacher->assignRole('subject_teacher');
        $openedByBothTabs = $this->version($teacher);
        $grant = fn (string $permission) => $this->actingAs($admin)
            ->post(route('identity.user-permissions.grant', $teacher), [
                'permission' => $permission,
                'version' => $openedByBothTabs,
            ]);

        $grant('students.photo')->assertSessionHasNoErrors();
        $grant('students.delete')->assertSessionHasErrors('version');

        $this->assertFalse(Gate::forUser($teacher->fresh())->allows('students.delete'));
    }

    public function test_super_admin_can_grant_permissions_user_manage_only_with_password_and_reason(): void
    {
        $superAdmin = User::factory()->withConfirmedTwoFactor()->create();
        $superAdmin->assignRole('super_admin');
        $teacher = User::factory()->create();
        $teacher->assignRole('subject_teacher');
        $grant = fn (array $body) => $this->actingAs($superAdmin)
            ->post(route('identity.user-permissions.grant', $teacher), [
                'permission' => 'permissions.user.manage',
                'version' => $this->version($teacher),
                ...$body,
            ]);

        $grant(['reason' => 'Delegating access management'])->assertRedirect(route('password.confirm'));
        $this->withSession($this->confirmedSession());
        $grant([])->assertSessionHasErrors('reason');
        $grant(['reason' => 'Delegating access management'])->assertSessionHasNoErrors();

        $this->assertTrue(Gate::forUser($teacher->fresh())->allows('permissions.user.manage'));
    }

    public function test_super_admin_cannot_grant_trash_purge_or_sms_manage_to_anyone_else(): void
    {
        $superAdmin = User::factory()->withConfirmedTwoFactor()->create();
        $superAdmin->assignRole('super_admin');
        $teacher = User::factory()->create();
        $teacher->assignRole('subject_teacher');

        foreach (['trash.purge', 'sms.manage'] as $permission) {
            $this->actingAs($superAdmin)
                ->withSession($this->confirmedSession())
                ->post(route('identity.user-permissions.grant', $teacher), [
                    'permission' => $permission,
                    'reason' => 'Attempt to hand out a super_admin permission',
                    'version' => $this->version($teacher),
                ])
                ->assertSessionHasErrors();

            $this->assertFalse(Gate::forUser($teacher->fresh())->allows($permission));
        }
    }

    public function test_revoke_and_reset_without_a_reason_are_refused(): void
    {
        $superAdmin = User::factory()->withConfirmedTwoFactor()->create();
        $superAdmin->assignRole('super_admin');
        $teacher = User::factory()->create();
        $teacher->assignRole('subject_teacher');
        $this->actingAs($superAdmin)->withSession($this->confirmedSession());

        $this->post(route('identity.user-permissions.revoke', $teacher), [
            'permission' => 'results.save',
            'version' => $this->version($teacher),
        ])->assertSessionHasErrors('reason');
        $this->post(route('identity.user-permissions.reset', $teacher), [
            'version' => $this->version($teacher),
        ])->assertSessionHasErrors('reason');

        $this->assertTrue(Gate::forUser($teacher->fresh())->allows('results.save'));
    }
}
