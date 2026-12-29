<?php

namespace Tests\Feature\Core;

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\CurrentLevelTerm;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\YearGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class SchoolSetupHomeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function userWith(string ...$permissions): User
    {
        $user = User::factory()->create(['two_factor_secret' => 'x', 'two_factor_confirmed_at' => now()]);
        foreach ($permissions as $name) {
            Permission::firstOrCreate(['name' => $name]);
        }
        $user->givePermissionTo($permissions);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user;
    }

    public function test_a_non_admin_with_the_view_permission_is_refused_the_home(): void
    {
        $user = $this->userWith('sections.view');

        $this->actingAs($user)->get(route('school-setup.index'))->assertForbidden();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('school-setup.index'))->assertRedirect(route('login'));
    }

    public function test_user_without_view_permission_gets_403(): void
    {
        $this->actingAs(User::factory()->create())->get(route('school-setup.index'))->assertForbidden();
    }

    public function test_home_shows_real_counts_current_year_and_terms(): void
    {
        $primary = Section::factory()->create(['code' => 'primary', 'name' => 'Primary', 'sort_order' => 1]);
        $other = Section::factory()->create(['code' => 'igcse', 'name' => 'IGCSE', 'sort_order' => 2]);
        $yearGroup = YearGroup::factory()->create(['section_id' => $primary->id]);
        SchoolClass::factory()->create(['year_group_id' => $yearGroup->id, 'stream' => 'A']);
        SchoolClass::factory()->create(['year_group_id' => $yearGroup->id, 'stream' => 'B']);

        $year = AcademicYear::factory()->current()->create(['year_label' => '2026-2027']);
        $term = Term::factory()->create(['academic_year_id' => $year->id, 'name' => 'Term 1', 'sort_order' => 1]);
        $levelTerm = LevelTerm::factory()->forLevel('primary')->create(['term_id' => $term->id]);
        CurrentLevelTerm::create(['level' => 'primary', 'level_term_id' => $levelTerm->id]);

        $user = $this->userWith('sections.view', 'academic_years.view');
        $user->assignRole(Role::firstOrCreate(['name' => 'admin']));

        $response = $this->actingAs($user)->get(route('school-setup.index'));

        $response->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('core/school-setup/index')
            ->where('academicYear.year_label', '2026-2027')
            ->has('sections', 2)
            ->where('sections.0.name', 'Primary')
            ->where('sections.0.year_groups_count', 1)
            ->where('sections.0.classes_count', 2)
            ->where('sections.1.classes_count', 0)
            ->has('terms', 1)
            ->where('terms.0.name', 'Term 1')
            ->where('currentTerms.primary', 'Term 1')
            ->where('currentTerms.secondary', null)
        );
        $this->assertSame($other->id, Section::orderBy('sort_order')->get()[1]->id);
    }

    public function test_an_admin_sees_every_section_on_the_home(): void
    {
        Section::factory()->create(['code' => 'primary', 'name' => 'Primary']);
        Section::factory()->create(['code' => 'igcse', 'name' => 'IGCSE']);

        $user = $this->userWith('sections.view');
        $user->assignRole(Role::firstOrCreate(['name' => 'admin']));
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($user)->get(route('school-setup.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('sections', 2));
    }

    public function test_home_works_when_no_academic_year_is_current(): void
    {
        $user = $this->userWith('sections.view');
        $user->assignRole(Role::firstOrCreate(['name' => 'admin']));
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($user)->get(route('school-setup.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('academicYear', null)->has('terms', 0));
    }
}
