<?php

namespace Tests\Feature\Core;

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\Term;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class TermTest extends TestCase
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

    public function test_term_routes_are_registered(): void
    {
        $this->assertTrue(Route::has('terms.store'));
        $this->assertTrue(Route::has('terms.update'));
    }

    // ── Authorization ─────────────────────────────────────────────────────────

    public function test_guest_is_redirected_on_store(): void
    {
        $year = AcademicYear::factory()->create();
        $this->post(route('terms.store', $year), [])->assertRedirect(route('login'));
    }

    public function test_user_without_manage_permission_cannot_store_term(): void
    {
        $user = User::factory()->create();
        $this->grantPermissions($user, 'terms.view');
        $this->actingAs($user);

        $year = AcademicYear::factory()->create();

        $this->post(route('terms.store', $year), [
            'name' => 'Term 1',
            'sort_order' => 1,
            'start_date' => $year->start_date->format('Y-m-d'),
            'end_date' => $year->end_date->format('Y-m-d'),
        ])->assertForbidden();
    }

    // ── Happy path ────────────────────────────────────────────────────────────

    public function test_store_creates_term_and_both_level_terms(): void
    {
        $user = User::factory()->create();
        $this->grantPermissions($user, 'terms.manage');
        $this->actingAs($user);

        $year = AcademicYear::factory()->create([
            'start_date' => '2026-09-01',
            'end_date' => '2027-06-30',
        ]);

        $this->post(route('terms.store', $year), [
            'name' => 'Term 1',
            'sort_order' => 1,
            'start_date' => '2026-09-01',
            'end_date' => '2026-12-19',
        ])->assertRedirect(route('academic-years.show', $year));

        $term = Term::where('academic_year_id', $year->id)->firstOrFail();
        $this->assertDatabaseHas('level_terms', ['term_id' => $term->id, 'level' => 'primary']);
        $this->assertDatabaseHas('level_terms', ['term_id' => $term->id, 'level' => 'secondary']);
    }

    // ── Validation: dates ─────────────────────────────────────────────────────

    public function test_term_dates_outside_year_are_rejected(): void
    {
        $user = User::factory()->create();
        $this->grantPermissions($user, 'terms.manage');
        $this->actingAs($user);

        $year = AcademicYear::factory()->create([
            'start_date' => '2026-09-01',
            'end_date' => '2027-06-30',
        ]);

        $this->post(route('terms.store', $year), [
            'name' => 'Term 1',
            'sort_order' => 1,
            'start_date' => '2026-08-01',  // before year start
            'end_date' => '2026-12-19',
        ])->assertSessionHasErrors();
    }

    public function test_overlapping_term_dates_are_rejected(): void
    {
        $user = User::factory()->create();
        $this->grantPermissions($user, 'terms.manage');
        $this->actingAs($user);

        $year = AcademicYear::factory()->create([
            'start_date' => '2026-09-01',
            'end_date' => '2027-06-30',
        ]);

        Term::factory()->create([
            'academic_year_id' => $year->id,
            'start_date' => '2026-09-01',
            'end_date' => '2026-12-19',
        ]);

        // Overlaps with existing Term 1
        $this->post(route('terms.store', $year), [
            'name' => 'Term 1 Duplicate',
            'sort_order' => 2,
            'start_date' => '2026-11-01',
            'end_date' => '2027-01-31',
        ])->assertSessionHasErrors();
    }

    // ── Policy unit checks ────────────────────────────────────────────────────

    public function test_policy_create_denied_without_manage_permission(): void
    {
        $user = User::factory()->create();
        $this->assertFalse($user->can('create', Term::class));
    }

    public function test_policy_create_granted_with_manage_permission(): void
    {
        $user = User::factory()->create();
        $this->grantPermissions($user, 'terms.manage');
        $this->assertTrue($user->can('create', Term::class));
    }

    public function test_policy_update_granted_with_manage_permission(): void
    {
        $user = User::factory()->create();
        $this->grantPermissions($user, 'terms.manage');
        $term = Term::factory()->create();
        $this->assertTrue($user->can('update', $term));
    }
}
