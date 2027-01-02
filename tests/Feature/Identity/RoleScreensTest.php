<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Modules\Identity\Actions\CreateRoleAction;
use App\Modules\Identity\Models\RoleSetting;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SectionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** The Roles list, create page and edit page (delegated roles, P2b): who sees what, and which numbers are shown. */
class RoleScreensTest extends TestCase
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
        $factory = in_array($role, ['super_admin', 'admin'], true) ? User::factory()->withConfirmedTwoFactor() : User::factory();
        $user = $factory->create();
        $user->assignRole($role);

        return $user;
    }

    private function customRole(User $actor, string $label = 'Librarian'): Role
    {
        return (new CreateRoleAction)->execute($actor, ['label' => $label, 'level' => 'staff', 'permissions' => ['students.view']], 'Library staff need their own role');
    }

    /** @return array<string, array<string, mixed>> */
    private function listed(User $viewer): array
    {
        $rows = [];
        $this->actingAs($viewer)->get(route('identity.roles.index'))->assertOk()->assertInertia(function (Assert $page) use (&$rows) {
            $rows = collect($page->toArray()['props']['roles'])->keyBy('name')->all();
        });

        return $rows;
    }

    public function test_admin_sees_every_role_below_admin_and_never_the_admin_or_owner_rows(): void
    {
        $rows = $this->listed($this->staff('admin'));

        $this->assertArrayHasKey('head_of_primary', $rows);
        $this->assertArrayHasKey('subject_teacher', $rows);
        $this->assertArrayNotHasKey('admin', $rows);
        $this->assertArrayNotHasKey('super_admin', $rows);
    }

    public function test_super_admin_sees_admin_rows_too(): void
    {
        $rows = $this->listed($this->staff('super_admin'));

        $this->assertArrayHasKey('admin', $rows);
        $this->assertArrayHasKey('super_admin', $rows);
    }

    public function test_holder_counts_are_real_and_only_on_rows_the_viewer_may_see(): void
    {
        $admin = $this->staff('admin');
        $this->staff('subject_teacher');
        $this->staff('subject_teacher');

        $rows = $this->listed($admin);

        $this->assertSame(2, $rows['subject_teacher']['holders']);
        $this->assertSame(0, $rows['head_of_secondary']['holders']);
    }

    public function test_built_in_roles_are_marked_system_and_custom_roles_are_editable(): void
    {
        $admin = $this->staff('admin');
        $custom = $this->customRole($admin);

        $rows = $this->listed($admin);

        $this->assertTrue($rows['subject_teacher']['is_system']);
        $this->assertFalse($rows['subject_teacher']['can_edit']);
        $this->assertFalse($rows[$custom->name]['is_system']);
        $this->assertTrue($rows[$custom->name]['can_edit']);
        $this->assertSame('Librarian', $rows[$custom->name]['label']);
        $this->assertSame(10, $rows[$custom->name]['rank']);
    }

    public function test_an_admin_may_not_edit_permissions_of_a_role_level_equal_to_their_own(): void
    {
        $rows = $this->listed($this->staff('super_admin'));

        $this->assertFalse($rows['super_admin']['can_edit_permissions']);
        $this->assertTrue($rows['admin']['can_edit_permissions']);
    }

    public function test_heads_deputies_and_teachers_get_403_on_all_three_pages(): void
    {
        $custom = $this->customRole($this->staff('admin'));

        foreach (['head_of_primary', 'deputy_lower_secondary', 'subject_teacher', 'admission_officer', 'parent'] as $role) {
            $user = $this->staff($role);
            $this->actingAs($user)->get(route('identity.roles.index'))->assertForbidden();
            $this->actingAs($user)->get(route('identity.roles.create'))->assertForbidden();
            $this->actingAs($user)->get(route('identity.roles.edit', $custom->name))->assertForbidden();
        }
    }

    public function test_create_page_lists_only_roles_below_the_viewer_to_copy_from(): void
    {
        $this->actingAs($this->staff('admin'))->get(route('identity.roles.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('identity/roles/form')
                ->where('mode', 'create')
                ->where('role', null)
                ->has('catalog')
                ->has('pinnedPermissions')
                ->where('roles', fn ($roles) => collect($roles)->pluck('name')->contains('head_of_primary')
                    && ! collect($roles)->pluck('name')->contains('admin')
                    && ! collect($roles)->pluck('name')->contains('super_admin')));
    }

    public function test_edit_page_loads_a_custom_role_with_its_version_and_holders(): void
    {
        $admin = $this->staff('admin');
        $custom = $this->customRole($admin);
        $this->staff('subject_teacher')->assignRole($custom->name);

        $this->actingAs($admin)->get(route('identity.roles.edit', $custom->name))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('identity/roles/form')
                ->where('mode', 'edit')
                ->where('role.label', 'Librarian')
                ->where('role.level', 'staff')
                ->where('role.permissions', ['students.view'])
                ->where('role.holders', 1)
                ->has('role.version'));
    }

    public function test_built_in_and_unknown_roles_have_no_edit_page(): void
    {
        $admin = $this->staff('admin');

        $this->actingAs($admin)->get(route('identity.roles.edit', 'subject_teacher'))->assertNotFound();
        $this->actingAs($admin)->get(route('identity.roles.edit', 'no_such_role'))->assertNotFound();
    }

    public function test_an_admin_cannot_open_the_edit_page_of_a_custom_role_ranked_at_or_above_them(): void
    {
        $owner = $this->staff('super_admin');
        $custom = $this->customRole($owner);
        RoleSetting::where('role_id', $custom->id)->update(['rank' => 95]);

        $this->actingAs($this->staff('admin'))->get(route('identity.roles.edit', $custom->name))->assertNotFound();
    }
}
