<?php

namespace Tests\Feature\Core;

use App\Models\User;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\YearGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ClassListFiltersTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::firstOrCreate(['name' => 'classes.view']);
        $this->admin = User::factory()->create(['two_factor_secret' => 'x', 'two_factor_confirmed_at' => now()]);
        $this->admin->givePermissionTo('classes.view');
        $this->admin->assignRole(Role::firstOrCreate(['name' => 'admin']));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** @return array{0: YearGroup, 1: YearGroup} */
    private function twoYearGroups(): array
    {
        $section = Section::factory()->create(['code' => 'primary', 'name' => 'Primary']);
        $one = YearGroup::factory()->create(['section_id' => $section->id, 'name' => 'Year 1']);
        $two = YearGroup::factory()->create(['section_id' => $section->id, 'name' => 'Year 2']);
        SchoolClass::factory()->create(['year_group_id' => $one->id, 'stream' => 'A', 'is_active' => true]);
        SchoolClass::factory()->create(['year_group_id' => $one->id, 'stream' => 'B', 'is_active' => false]);
        SchoolClass::factory()->create(['year_group_id' => $two->id, 'stream' => 'A', 'is_active' => true]);

        return [$one, $two];
    }

    public function test_counts_cover_the_whole_scope_whatever_the_status_filter(): void
    {
        $this->twoYearGroups();

        $this->actingAs($this->admin)->get(route('classes.index', ['status' => 'inactive']))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('classes', 1)
                ->where('counts', ['all' => 3, 'active' => 2, 'inactive' => 1])
                ->where('listState.status', 'inactive'));
    }

    public function test_status_active_hides_inactive_classes(): void
    {
        $this->twoYearGroups();

        $this->actingAs($this->admin)->get(route('classes.index', ['status' => 'active']))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('classes', 2));
    }

    public function test_unknown_status_is_ignored(): void
    {
        $this->twoYearGroups();

        $this->actingAs($this->admin)->get(route('classes.index', ['status' => 'bogus']))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('classes', 3)->where('listState.status', 'all'));
    }

    public function test_search_matches_year_group_name_and_stream(): void
    {
        $this->twoYearGroups();

        $this->actingAs($this->admin)->get(route('classes.index', ['q' => 'Year 2']))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('classes', 1)->where('listState.q', 'Year 2'));

        $this->actingAs($this->admin)->get(route('classes.index', ['q' => 'B']))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('classes', 1));
    }

    public function test_search_treats_percent_as_plain_text(): void
    {
        $this->twoYearGroups();

        $this->actingAs($this->admin)->get(route('classes.index', ['q' => '%']))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('classes', 0));
    }

    public function test_counts_stay_inside_the_viewers_sections(): void
    {
        $this->twoYearGroups();
        $user = User::factory()->create();
        $user->givePermissionTo('classes.view');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($user)->get(route('classes.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('classes', 0)->where('counts.all', 0));
    }
}
