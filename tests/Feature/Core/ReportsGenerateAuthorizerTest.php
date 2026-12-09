<?php

namespace Tests\Feature\Core;

use App\Models\User;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\YearGroup;
use App\Modules\Core\Support\ReportsGenerateAuthorizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ReportsGenerateAuthorizerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::firstOrCreate(['name' => 'reports.generate']);
    }

    private function classInSection(string $sectionCode): SchoolClass
    {
        $section = Section::factory()->create(['code' => $sectionCode]);
        $yg = YearGroup::factory()->create(['section_id' => $section->id]);

        return SchoolClass::factory()->create(['year_group_id' => $yg->id]);
    }

    // ── No permission ─────────────────────────────────────────────────────────

    public function test_user_without_reports_generate_permission_is_refused(): void
    {
        $user = User::factory()->create();
        $class = $this->classInSection('primary');

        $this->assertFalse(ReportsGenerateAuthorizer::check($user, $class));
    }

    // ── Unrestricted roles ────────────────────────────────────────────────────

    public function test_super_admin_is_allowed_for_any_section(): void
    {
        $role = Role::firstOrCreate(['name' => 'super_admin']);
        $role->givePermissionTo('reports.generate');
        $user = User::factory()->create();
        $user->assignRole($role);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $class = $this->classInSection('igcse');

        $this->assertTrue(ReportsGenerateAuthorizer::check($user, $class));
    }

    public function test_head_of_primary_is_allowed_for_any_section(): void
    {
        $role = Role::firstOrCreate(['name' => 'head_of_primary']);
        $role->givePermissionTo('reports.generate');
        $user = User::factory()->create();
        $user->assignRole($role);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $class = $this->classInSection('igcse');

        $this->assertTrue(ReportsGenerateAuthorizer::check($user, $class));
    }

    // ── Direct per-user grant ─────────────────────────────────────────────────

    public function test_direct_permission_grant_allows_any_section(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('reports.generate');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // Direct grant, secondary section — should be allowed.
        $class = $this->classInSection('igcse');

        $this->assertTrue(ReportsGenerateAuthorizer::check($user, $class));
    }

    // ── Role-derived permission: primary/early_years only ─────────────────────

    public function test_homeroom_teacher_role_allows_primary_section(): void
    {
        $role = Role::firstOrCreate(['name' => 'homeroom_teacher']);
        $role->givePermissionTo('reports.generate');
        $user = User::factory()->create();
        $user->assignRole($role);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $class = $this->classInSection('primary');

        $this->assertTrue(ReportsGenerateAuthorizer::check($user, $class));
    }

    public function test_homeroom_teacher_role_allows_early_years_section(): void
    {
        $role = Role::firstOrCreate(['name' => 'homeroom_teacher']);
        $role->givePermissionTo('reports.generate');
        $user = User::factory()->create();
        $user->assignRole($role);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $class = $this->classInSection('early_years');

        $this->assertTrue(ReportsGenerateAuthorizer::check($user, $class));
    }

    public function test_homeroom_teacher_role_refuses_secondary_section(): void
    {
        $role = Role::firstOrCreate(['name' => 'homeroom_teacher']);
        $role->givePermissionTo('reports.generate');
        $user = User::factory()->create();
        $user->assignRole($role);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $class = $this->classInSection('igcse');

        $this->assertFalse(ReportsGenerateAuthorizer::check($user, $class));
    }

    public function test_assistant_teacher_role_refuses_secondary_section(): void
    {
        $role = Role::firstOrCreate(['name' => 'assistant_teacher']);
        $role->givePermissionTo('reports.generate');
        $user = User::factory()->create();
        $user->assignRole($role);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $class = $this->classInSection('a_level');

        $this->assertFalse(ReportsGenerateAuthorizer::check($user, $class));
    }

    public function test_direct_grant_beats_role_restriction_for_secondary(): void
    {
        // Role-only teacher who also received a direct per-user grant.
        $role = Role::firstOrCreate(['name' => 'homeroom_teacher']);
        $role->givePermissionTo('reports.generate');
        $user = User::factory()->create();
        $user->assignRole($role);
        $user->givePermissionTo('reports.generate'); // direct grant added on top
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $class = $this->classInSection('igcse');

        $this->assertTrue(ReportsGenerateAuthorizer::check($user, $class));
    }
}
