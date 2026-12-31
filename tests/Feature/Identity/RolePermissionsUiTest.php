<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Identity\Models\UserPermissionRevoke;
use App\Modules\Identity\Services\EffectivePermissionService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class RolePermissionsUiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function confirmedSession(): array
    {
        return ['auth.password_confirmed_at' => time()];
    }

    private function version(string $role): string
    {
        return app(EffectivePermissionService::class)->roleVersion(Role::findByName($role));
    }

    public function test_super_admin_can_view_role_permissions_matrix(): void
    {
        $superAdmin = User::factory()->withConfirmedTwoFactor()->create();
        $superAdmin->assignRole('super_admin');

        $response = $this->actingAs($superAdmin)->get(route('identity.role-permissions.index'));

        $response->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('identity/role-permissions')
                ->has('roles', 14)
                ->has('catalog')
                ->has('pinnedPermissions')
                ->has('adminFloorPermissions')
                ->has('descriptions', 73)
                ->has('sensitivePermissions')
                ->has('superAdminOnlyPermissions')
                ->where('viewerIsSuperAdmin', true)
                ->where('viewerIsAdmin', true)
            );
    }

    public function test_non_super_admin_roles_cannot_view_or_update_role_permissions(): void
    {
        foreach (['admin', 'head_of_primary', 'homeroom_teacher', 'parent'] as $roleName) {
            $user = User::factory()->withConfirmedTwoFactor()->create();
            $user->assignRole($roleName);

            $this->actingAs($user)
                ->get(route('identity.role-permissions.index'))
                ->assertStatus(403);

            $this->actingAs($user)
                ->withSession($this->confirmedSession())
                ->patch(route('identity.role-permissions.update', 'subject_teacher'), [
                    'permissions' => ['results.save'],
                    'reason' => 'Testing unauthorized update attempt',
                    'version' => $this->version('subject_teacher'),
                ])
                ->assertStatus(403);
        }
    }

    public function test_role_permissions_update_requires_password_confirmation(): void
    {
        $superAdmin = User::factory()->withConfirmedTwoFactor()->create();
        $superAdmin->assignRole('super_admin');
        // Without password_confirmed_at in session, password.confirm redirects to confirm-password
        $response = $this->actingAs($superAdmin)
            ->patch(route('identity.role-permissions.update', 'subject_teacher'), [
                'permissions' => ['results.save'],
                'reason' => 'Valid reason with ten plus chars',
                'version' => $this->version('subject_teacher'),
            ]);

        $response->assertRedirect(route('password.confirm'));
    }

    public function test_role_permissions_update_requires_reason_at_least_10_chars(): void
    {
        $superAdmin = User::factory()->withConfirmedTwoFactor()->create();
        $superAdmin->assignRole('super_admin');
        $role = Role::findByName('subject_teacher');

        $response = $this->actingAs($superAdmin)
            ->withSession($this->confirmedSession())
            ->patch(route('identity.role-permissions.update', 'subject_teacher'), [
                'permissions' => ['results.save'],
                'reason' => 'short',
                'version' => $this->version('subject_teacher'),
            ]);

        $response->assertSessionHasErrors('reason');
    }

    public function test_super_admin_role_is_not_editable_and_pinned_cannot_be_added_to_other_roles(): void
    {
        $superAdmin = User::factory()->withConfirmedTwoFactor()->create();
        $superAdmin->assignRole('super_admin');

        $this->actingAs($superAdmin)
            ->withSession($this->confirmedSession())
            ->patch(route('identity.role-permissions.update', 'super_admin'), [
                'permissions' => ['students.view'],
                'reason' => 'Attempt to modify super_admin role',
                'version' => $this->version('super_admin'),
            ])
            ->assertSessionHasErrors();

        foreach (['trash.purge', 'sms.manage', 'roles.manage', 'permissions.user.manage'] as $pinned) {
            $this->actingAs($superAdmin)
                ->withSession($this->confirmedSession())
                ->patch(route('identity.role-permissions.update', 'subject_teacher'), [
                    'permissions' => ['results.save', $pinned],
                    'reason' => "Attempt to add pinned {$pinned}",
                    'version' => $this->version('subject_teacher'),
                ])
                ->assertSessionHasErrors();
        }
    }

    public function test_permissions_reserved_for_admin_cannot_be_added_below_admin(): void
    {
        $superAdmin = User::factory()->withConfirmedTwoFactor()->create();
        $superAdmin->assignRole('super_admin');

        foreach (['deputy.all_classes', 'files.download', 'sms.center', 'sms.audit.all'] as $permission) {
            $this->actingAs($superAdmin)
                ->withSession($this->confirmedSession())
                ->patch(route('identity.role-permissions.update', 'subject_teacher'), [
                    'permissions' => ['results.save', $permission],
                    'reason' => "Attempt to add {$permission}",
                    'version' => $this->version('subject_teacher'),
                ])
                ->assertSessionHasErrors('permissions');
        }
    }

    public function test_admin_role_can_be_saved_while_keeping_its_pinned_permission(): void
    {
        $superAdmin = User::factory()->withConfirmedTwoFactor()->create();
        $superAdmin->assignRole('super_admin');
        $permissions = Role::findByName('admin')->permissions->pluck('name')->reject(fn ($p) => $p === 'students.delete')->values()->all();

        $this->actingAs($superAdmin)
            ->withSession($this->confirmedSession())
            ->patch(route('identity.role-permissions.update', 'admin'), [
                'permissions' => $permissions,
                'reason' => 'Admins should not delete students',
                'version' => $this->version('admin'),
            ])
            ->assertSessionHasNoErrors();

        $this->assertTrue(Role::findByName('admin')->hasPermissionTo('permissions.user.manage'));
        $this->assertFalse(Role::findByName('admin')->hasPermissionTo('students.delete'));
    }

    public function test_updating_role_defaults_resets_cache_updates_gate_and_logs_audit(): void
    {
        $superAdmin = User::factory()->withConfirmedTwoFactor()->create();
        $superAdmin->assignRole('super_admin');

        $teacher = User::factory()->create();
        $teacher->assignRole('subject_teacher');
        $this->assertFalse(Gate::forUser($teacher)->allows('students.add'));

        $role = Role::findByName('subject_teacher');
        $currentPerms = $role->permissions->pluck('name')->all();

        $response = $this->actingAs($superAdmin)
            ->withSession($this->confirmedSession())
            ->patch(route('identity.role-permissions.update', 'subject_teacher'), [
                'permissions' => array_values(array_unique([...$currentPerms, 'students.add'])),
                'reason' => 'Allow subject teachers to add students',
                'version' => $this->version('subject_teacher'),
            ]);

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();

        // Immediate Gate check without manual cache clear
        $this->assertTrue(Gate::forUser($teacher->fresh())->allows('students.add'));

        $audit = AuditEvent::where('action', 'role.permissions_changed')->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertSame($superAdmin->id, $audit->actor_id);
        $this->assertSame('Allow subject teachers to add students', $audit->after_json['reason'] ?? null);
    }

    public function test_adversarial_two_tabs_on_role_toggles_second_submit_is_a_conflict(): void
    {
        $superAdmin = User::factory()->withConfirmedTwoFactor()->create();
        $superAdmin->assignRole('super_admin');
        $openedByBothTabs = $this->version('subject_teacher');
        $save = fn (array $permissions) => $this->actingAs($superAdmin)
            ->withSession($this->confirmedSession())
            ->patch(route('identity.role-permissions.update', 'subject_teacher'), [
                'permissions' => $permissions,
                'reason' => 'Concurrent edit from two tabs',
                'version' => $openedByBothTabs,
            ]);

        $save(['results.save'])->assertSessionHasNoErrors();
        $save(['students.view'])->assertSessionHasErrors('version');

        $this->assertSame(['results.save'], Role::findByName('subject_teacher')->permissions->pluck('name')->all());
    }

    public function test_role_page_query_count_grows_by_at_most_one_per_role(): void
    {
        $superAdmin = User::factory()->withConfirmedTwoFactor()->create();
        $superAdmin->assignRole('super_admin');
        $count = function () use ($superAdmin) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($superAdmin)->get(route('identity.role-permissions.index'))->assertOk();

            return count(DB::getQueryLog());
        };

        $count();
        $before = $count();
        foreach (['extra_one', 'extra_two', 'extra_three'] as $name) {
            Role::create(['name' => $name])->givePermissionTo('students.view');
        }

        // roleVersion() runs one query per role (optimistic lock, left as is). Nothing else grows with roles or permissions.
        $this->assertLessThanOrEqual($before + 3, $count());
    }

    public function test_deactivated_super_admin_with_valid_session_is_denied(): void
    {
        $superAdmin = User::factory()->withConfirmedTwoFactor()->create(['is_active' => false]);
        $superAdmin->assignRole('super_admin');

        $this->assertFalse(Gate::forUser($superAdmin)->allows('roles.manage'));
        $this->actingAs($superAdmin)
            ->get(route('identity.role-permissions.index'))
            ->assertRedirect(route('login'));
    }

    public function test_inertia_auth_abilities_matches_gate_for_five_users(): void
    {
        $allPermissions = Permission::pluck('name')->all();

        $superAdmin = User::factory()->withConfirmedTwoFactor()->create();
        $superAdmin->assignRole('super_admin');

        $admin = User::factory()->withConfirmedTwoFactor()->create();
        $admin->assignRole('admin');

        $head = User::factory()->create();
        $head->assignRole('head_of_primary');

        $teacherWithOverride = User::factory()->create();
        $teacherWithOverride->assignRole('homeroom_teacher');
        $teacherWithOverride->givePermissionTo('students.delete');
        UserPermissionRevoke::create([
            'user_id' => $teacherWithOverride->id,
            'permission_id' => Permission::findByName('results.save')->id,
            'revoked_by' => $superAdmin->id,
        ]);

        $parent = User::factory()->create();
        $parent->assignRole('parent');

        foreach ([$superAdmin, $admin, $head, $teacherWithOverride, $parent] as $user) {
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            // A parent-only account is sent to the portal on purpose (7a-2); its shared props are read there.
            if ($user->hasRole('parent')) {
                $this->actingAs($user)->get('/dashboard')->assertRedirect(route('portal.home'));
            }
            $response = $this->actingAs($user)->get($user->hasRole('parent') ? route('portal.home') : '/dashboard');
            $response->assertOk();

            $shared = $response->viewData('page')['props']['auth']['abilities'] ?? [];
            $expected = collect($allPermissions)
                ->filter(fn (string $perm) => Gate::forUser($user)->allows($perm))
                ->values()
                ->all();

            sort($shared);
            sort($expected);

            $this->assertSame($expected, $shared, "Inertia abilities mismatch for user {$user->id}");
        }
    }
}
