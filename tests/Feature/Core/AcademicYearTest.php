<?php

namespace Tests\Feature\Core;

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\CurrentLevelTerm;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Term;
use Database\Seeders\AcademicYearSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class AcademicYearTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function grantPermissions(User $user, string ...$names): void
    {
        foreach ($names as $name) {
            Permission::firstOrCreate(['name' => $name]);
        }
        $user->givePermissionTo($names);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    // ── Route registration ────────────────────────────────────────────────────

    public function test_academic_years_routes_are_registered(): void
    {
        $this->assertTrue(Route::has('academic-years.index'));
        $this->assertTrue(Route::has('academic-years.show'));
        $this->assertTrue(Route::has('academic-years.store'));
        $this->assertTrue(Route::has('academic-years.update'));
        $this->assertTrue(Route::has('academic-years.set-current'));
    }

    // ── Guest redirect ────────────────────────────────────────────────────────

    public function test_guest_is_redirected_on_index(): void
    {
        $this->get(route('academic-years.index'))->assertRedirect(route('login'));
    }

    // ── Authorization: viewAny ────────────────────────────────────────────────

    public function test_user_without_view_permission_gets_403_on_index(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('academic-years.index'))->assertForbidden();
    }

    public function test_a_non_admin_with_only_the_view_permission_is_refused_the_index(): void
    {
        $user = User::factory()->create();
        $this->grantPermissions($user, 'academic_years.view');
        $this->actingAs($user);

        $this->get(route('academic-years.index'))->assertForbidden();
    }

    public function test_user_with_view_permission_sees_index(): void
    {
        $user = User::factory()->create();
        $this->grantPermissions($user, 'academic_years.view');
        $user->forceFill(['two_factor_secret' => 'x', 'two_factor_confirmed_at' => now()])->save();
        $user->assignRole(Role::firstOrCreate(['name' => 'admin']));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($user);

        $this->get(route('academic-years.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('core/academic-years/index'));
    }

    // ── Authorization: create ─────────────────────────────────────────────────

    public function test_user_without_manage_permission_cannot_create(): void
    {
        $user = User::factory()->create();
        $this->grantPermissions($user, 'academic_years.view');
        $this->actingAs($user);

        $this->post(route('academic-years.store'), [
            'year_label' => '2026-2027',
            'start_date' => '2026-09-01',
            'end_date' => '2027-06-30',
        ])->assertForbidden();
    }

    public function test_user_with_manage_permission_can_create_year(): void
    {
        $user = User::factory()->create();
        $this->grantPermissions($user, 'academic_years.view', 'academic_years.manage');
        $this->actingAs($user);

        $this->post(route('academic-years.store'), [
            'year_label' => '2026-2027',
            'start_date' => '2026-09-01',
            'end_date' => '2027-06-30',
        ])->assertRedirect();

        $this->assertDatabaseHas('academic_years', ['year_label' => '2026-2027']);
    }

    // ── Validation ────────────────────────────────────────────────────────────

    public function test_duplicate_year_label_is_rejected(): void
    {
        $user = User::factory()->create();
        $this->grantPermissions($user, 'academic_years.manage');
        $this->actingAs($user);

        AcademicYear::factory()->create(['year_label' => '2025-2026']);

        $this->post(route('academic-years.store'), [
            'year_label' => '2025-2026',
            'start_date' => '2025-09-01',
            'end_date' => '2026-06-30',
        ])->assertSessionHasErrors('year_label');
    }

    public function test_end_date_before_start_date_is_rejected(): void
    {
        $user = User::factory()->create();
        $this->grantPermissions($user, 'academic_years.manage');
        $this->actingAs($user);

        $this->post(route('academic-years.store'), [
            'year_label' => '2024-2025',
            'start_date' => '2025-09-01',
            'end_date' => '2024-06-30',
        ])->assertSessionHasErrors('end_date');
    }

    // ── SetCurrentAcademicYearAction ──────────────────────────────────────────

    public function test_set_current_switches_is_current_flag(): void
    {
        $user = User::factory()->create();
        $this->grantPermissions($user, 'academic_years.view', 'academic_years.manage');
        $this->actingAs($user);

        $old = AcademicYear::factory()->create([
            'is_current' => true,
            'start_date' => '2024-08-01',
            'end_date' => '2025-07-31',
            'year_label' => '2024-2025',
        ]);
        $new = AcademicYear::factory()->create([
            'is_current' => false,
            'start_date' => '2025-08-01',
            'end_date' => '2026-07-31',
            'year_label' => '2025-2026',
        ]);

        // Seed both levels' Term 1 for the new year (required pre-flight)
        $term1 = Term::factory()->create(['academic_year_id' => $new->id, 'sort_order' => 1]);
        $ltP = LevelTerm::factory()->create(['term_id' => $term1->id, 'level' => 'primary']);
        $ltS = LevelTerm::factory()->create(['term_id' => $term1->id, 'level' => 'secondary']);

        // Seed current pointers for old year
        $oldTerm1 = Term::factory()->create(['academic_year_id' => $old->id, 'sort_order' => 1]);
        $oldLtP = LevelTerm::factory()->create(['term_id' => $oldTerm1->id, 'level' => 'primary', 'status' => 'open']);
        $oldLtS = LevelTerm::factory()->create(['term_id' => $oldTerm1->id, 'level' => 'secondary', 'status' => 'open']);
        CurrentLevelTerm::create(['level' => 'primary', 'level_term_id' => $oldLtP->id]);
        CurrentLevelTerm::create(['level' => 'secondary', 'level_term_id' => $oldLtS->id]);

        $this->post(route('academic-years.set-current', $new))->assertRedirect();

        $this->assertDatabaseHas('academic_years', ['id' => $new->id, 'is_current' => true]);
        $this->assertDatabaseHas('academic_years', ['id' => $old->id, 'is_current' => false]);
        $this->assertDatabaseHas('current_level_terms', ['level' => 'primary', 'level_term_id' => $ltP->id]);
        $this->assertDatabaseHas('current_level_terms', ['level' => 'secondary', 'level_term_id' => $ltS->id]);
    }

    public function test_set_current_refused_when_term1_missing_for_a_level(): void
    {
        $user = User::factory()->create();
        $this->grantPermissions($user, 'academic_years.manage');
        $this->actingAs($user);

        $old = AcademicYear::factory()->create([
            'is_current' => true,
            'start_date' => '2024-08-01',
            'end_date' => '2025-07-31',
            'year_label' => '2024-2025',
        ]);
        $new = AcademicYear::factory()->create([
            'is_current' => false,
            'start_date' => '2025-08-01',
            'end_date' => '2026-07-31',
            'year_label' => '2025-2026',
        ]);

        // Only primary Term 1 exists — no secondary
        $term1 = Term::factory()->create(['academic_year_id' => $new->id, 'sort_order' => 1]);
        LevelTerm::factory()->create(['term_id' => $term1->id, 'level' => 'primary']);

        $oldTerm1 = Term::factory()->create(['academic_year_id' => $old->id, 'sort_order' => 1]);
        $oldLtP = LevelTerm::factory()->create(['term_id' => $oldTerm1->id, 'level' => 'primary']);
        $oldLtS = LevelTerm::factory()->create(['term_id' => $oldTerm1->id, 'level' => 'secondary']);
        CurrentLevelTerm::create(['level' => 'primary', 'level_term_id' => $oldLtP->id]);
        CurrentLevelTerm::create(['level' => 'secondary', 'level_term_id' => $oldLtS->id]);

        $this->post(route('academic-years.set-current', $new))->assertSessionHasErrors();

        // Old year should still be current
        $this->assertDatabaseHas('academic_years', ['id' => $old->id, 'is_current' => true]);
    }

    public function test_set_current_refuses_earlier_year(): void
    {
        $user = User::factory()->create();
        $this->grantPermissions($user, 'academic_years.manage');
        $this->actingAs($user);

        $newer = AcademicYear::factory()->create([
            'is_current' => true,
            'start_date' => '2025-08-01',
            'end_date' => '2026-07-31',
            'year_label' => '2025-2026',
        ]);
        $older = AcademicYear::factory()->create([
            'is_current' => false,
            'start_date' => '2024-08-01',
            'end_date' => '2025-07-31',
            'year_label' => '2024-2025',
        ]);

        $this->post(route('academic-years.set-current', $older))->assertSessionHasErrors('year');

        $this->assertDatabaseHas('academic_years', ['id' => $newer->id, 'is_current' => true]);
        $this->assertDatabaseHas('academic_years', ['id' => $older->id, 'is_current' => false]);
    }

    public function test_reseeding_does_not_overwrite_current_level_term(): void
    {
        // Create a custom current pointer pointing to some other level term.
        $customYear = AcademicYear::factory()->create(['is_current' => true]);
        $customTerm = Term::factory()->create(['academic_year_id' => $customYear->id, 'sort_order' => 1]);
        $customLtP = LevelTerm::factory()->create(['term_id' => $customTerm->id, 'level' => 'primary']);
        $customLtS = LevelTerm::factory()->create(['term_id' => $customTerm->id, 'level' => 'secondary']);
        CurrentLevelTerm::create(['level' => 'primary', 'level_term_id' => $customLtP->id]);
        CurrentLevelTerm::create(['level' => 'secondary', 'level_term_id' => $customLtS->id]);

        // Run the seeder — it would normally point to Term 1 of 2026-2027.
        (new AcademicYearSeeder)->run();

        // Pointer must NOT have been overwritten.
        $this->assertDatabaseHas('current_level_terms', ['level' => 'primary', 'level_term_id' => $customLtP->id]);
        $this->assertDatabaseHas('current_level_terms', ['level' => 'secondary', 'level_term_id' => $customLtS->id]);
    }

    // ── Policy unit checks ────────────────────────────────────────────────────

    public function test_policy_view_any_denied_without_permission(): void
    {
        $user = User::factory()->create();
        $this->assertFalse($user->can('viewAny', AcademicYear::class));
    }

    public function test_policy_create_denied_without_manage_permission(): void
    {
        $user = User::factory()->create();
        $this->grantPermissions($user, 'academic_years.view');
        $this->assertFalse($user->can('create', AcademicYear::class));
    }

    public function test_policy_create_granted_with_manage_permission(): void
    {
        $user = User::factory()->create();
        $this->grantPermissions($user, 'academic_years.manage');
        $this->assertTrue($user->can('create', AcademicYear::class));
    }

    // -- Show page (UI-1d) ---------------------------------------------------

    /** @return array{year: AcademicYear, primary: LevelTerm, secondary: LevelTerm} */
    private function yearWithBothLevels(): array
    {
        $year = AcademicYear::factory()->create(['is_current' => true]);
        $term = Term::factory()->create(['academic_year_id' => $year->id, 'sort_order' => 1]);
        $primary = LevelTerm::factory()->create(['term_id' => $term->id, 'level' => 'primary']);
        $secondary = LevelTerm::factory()->create(['term_id' => $term->id, 'level' => 'secondary']);
        CurrentLevelTerm::create(['level' => 'primary', 'level_term_id' => $primary->id]);

        return compact('year', 'primary', 'secondary');
    }

    public function test_show_can_manage_follows_the_manage_permission(): void
    {
        ['year' => $year] = $this->yearWithBothLevels();

        $viewer = User::factory()->create();
        $this->grantPermissions($viewer, 'academic_years.view');
        $this->actingAs($viewer)->get(route('academic-years.show', $year))->assertForbidden();

        $admin = User::factory()->create();
        $this->grantPermissions($admin, 'academic_years.view', 'academic_years.manage');
        $admin->forceFill(['two_factor_secret' => 'x', 'two_factor_confirmed_at' => now()])->save();
        $admin->assignRole(Role::firstOrCreate(['name' => 'admin']));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($admin)->get(route('academic-years.show', $year))
            ->assertInertia(fn ($p) => $p->where('canManage', true));
    }

    public function test_head_of_primary_can_switch_primary_row_only_and_current_row_is_flagged(): void
    {
        ['year' => $year, 'primary' => $primary, 'secondary' => $secondary] = $this->yearWithBothLevels();

        $head = $this->headOfPrimary();
        $this->grantPermissions($head, 'academic_years.view');

        $this->actingAs($head)->get(route('academic-years.show', $year))->assertOk()->assertInertia(fn ($p) => $p
            ->where('canManage', false)
            ->where('academicYear.terms.0.level_terms', fn ($rows) => collect($rows)->contains(fn ($r) => $r['id'] === $primary->id && $r['can_switch'] === true && $r['is_current'] === true)
                && collect($rows)->contains(fn ($r) => $r['id'] === $secondary->id && $r['can_switch'] === false && $r['is_current'] === false)));
    }

    public function test_show_query_count_does_not_grow_with_terms(): void
    {
        ['year' => $year] = $this->yearWithBothLevels();
        $admin = User::factory()->create();
        $this->grantPermissions($admin, 'academic_years.view', 'academic_years.manage', 'level_terms.manage');
        $this->actingAs($admin);

        $count = function () use ($year): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('academic-years.show', $year))->assertOk();

            return count(DB::getQueryLog());
        };
        $count();
        $one = $count();
        foreach ([2, 3] as $order) {
            $t = Term::factory()->create(['academic_year_id' => $year->id, 'sort_order' => $order, 'name' => "Extra {$order}"]);
            LevelTerm::factory()->create(['term_id' => $t->id, 'level' => 'primary']);
            LevelTerm::factory()->create(['term_id' => $t->id, 'level' => 'secondary']);
        }

        $this->assertSame($one, $count());
    }

    public function test_switch_current_flashes_a_message(): void
    {
        $user = $this->headOfPrimary();
        $year = AcademicYear::factory()->create(['is_current' => true]);
        $t1 = Term::factory()->create(['academic_year_id' => $year->id, 'sort_order' => 1, 'name' => 'Term 1']);
        $t2 = Term::factory()->create(['academic_year_id' => $year->id, 'sort_order' => 2, 'name' => 'Term 2']);
        $lt1 = LevelTerm::factory()->create(['term_id' => $t1->id, 'level' => 'primary']);
        $lt2 = LevelTerm::factory()->create(['term_id' => $t2->id, 'level' => 'primary']);
        CurrentLevelTerm::create(['level' => 'primary', 'level_term_id' => $lt1->id]);

        $this->actingAs($user)->post(route('level-terms.switch-current', $lt2))
            ->assertSessionHas('message', 'Term 2 is now the current term for Primary.');
    }

    private function headOfPrimary(): User
    {
        $user = User::factory()->create();
        $user->sections()->attach(Section::firstOrCreate(['code' => 'primary'], ['name' => 'Primary', 'sort_order' => 0]));
        $this->grantPermissions($user, 'level_terms.manage');

        return $user;
    }
}
