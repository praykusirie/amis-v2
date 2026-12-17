<?php

namespace Tests\Feature\Core;

use App\Models\User;
use App\Modules\Core\Actions\CloseTermAction;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\CurrentLevelTerm;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Term;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class LevelTermTest extends TestCase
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

    private function userWithSections(string ...$sectionCodes): User
    {
        $user = User::factory()->create();

        foreach ($sectionCodes as $code) {
            $section = Section::firstOrCreate(['code' => $code], ['name' => $code, 'sort_order' => 0]);
            $user->sections()->attach($section);
        }

        return $user;
    }

    private function adminUser(): User
    {
        $user = User::factory()->withConfirmedTwoFactor()->create();
        $user->assignRole(Role::firstOrCreate(['name' => 'admin']));
        $this->grantPermissions($user, 'level_terms.manage');

        return $user;
    }

    private function makeLevelTerm(string $level, string $status = 'open', bool $isLocked = false): LevelTerm
    {
        $year = AcademicYear::factory()->create(['is_current' => true]);
        $term = Term::factory()->create(['academic_year_id' => $year->id]);

        return LevelTerm::factory()->create([
            'term_id' => $term->id,
            'level' => $level,
            'status' => $status,
            'is_locked' => $isLocked,
        ]);
    }

    // ── Authorization: manageLevel ────────────────────────────────────────────

    public function test_user_without_manage_permission_cannot_close_term(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $lt = $this->makeLevelTerm('primary');

        $this->post(route('level-terms.close', $lt))->assertForbidden();
    }

    public function test_head_of_primary_can_close_primary_level_term(): void
    {
        $user = $this->userWithSections('primary');
        $this->grantPermissions($user, 'level_terms.manage');
        $this->actingAs($user);

        $lt = $this->makeLevelTerm('primary');

        $this->post(route('level-terms.close', $lt))->assertRedirect();

        $this->assertDatabaseHas('level_terms', [
            'id' => $lt->id,
            'status' => 'closed',
            'is_locked' => true,
        ]);
    }

    public function test_head_of_primary_cannot_close_secondary_level_term(): void
    {
        $user = $this->userWithSections('primary');
        $this->grantPermissions($user, 'level_terms.manage');
        $this->actingAs($user);

        $lt = $this->makeLevelTerm('secondary');

        $this->post(route('level-terms.close', $lt))->assertForbidden();
    }

    public function test_head_of_secondary_cannot_manage_primary_level_term(): void
    {
        $user = $this->userWithSections('lower_secondary');
        $this->grantPermissions($user, 'level_terms.manage');
        $this->actingAs($user);

        $lt = $this->makeLevelTerm('primary');

        $this->post(route('level-terms.close', $lt))->assertForbidden();
    }

    // ── SwitchCurrentTermAction ───────────────────────────────────────────────

    public function test_switch_current_auto_locks_previous_term(): void
    {
        $user = $this->userWithSections('primary');
        $this->grantPermissions($user, 'level_terms.manage');
        $this->actingAs($user);

        $year = AcademicYear::factory()->create(['is_current' => true]);
        $term1 = Term::factory()->create(['academic_year_id' => $year->id, 'sort_order' => 1, 'name' => 'Term 1']);
        $term2 = Term::factory()->create(['academic_year_id' => $year->id, 'sort_order' => 2, 'name' => 'Term 2']);

        $lt1 = LevelTerm::factory()->create(['term_id' => $term1->id, 'level' => 'primary', 'status' => 'open']);
        $lt2 = LevelTerm::factory()->create(['term_id' => $term2->id, 'level' => 'primary', 'status' => 'open']);

        CurrentLevelTerm::create(['level' => 'primary', 'level_term_id' => $lt1->id]);

        $this->post(route('level-terms.switch-current', $lt2))->assertRedirect();

        $this->assertDatabaseHas('level_terms', ['id' => $lt1->id, 'status' => 'closed', 'is_locked' => true]);
        $this->assertDatabaseHas('level_terms', ['id' => $lt2->id, 'status' => 'open']);
        $this->assertDatabaseHas('current_level_terms', ['level' => 'primary', 'level_term_id' => $lt2->id]);
    }

    public function test_backward_switch_is_refused(): void
    {
        $user = $this->userWithSections('primary');
        $this->grantPermissions($user, 'level_terms.manage');
        $this->actingAs($user);

        $year = AcademicYear::factory()->create(['is_current' => true]);
        $term1 = Term::factory()->create(['academic_year_id' => $year->id, 'sort_order' => 1, 'name' => 'Term 1']);
        $term2 = Term::factory()->create(['academic_year_id' => $year->id, 'sort_order' => 2, 'name' => 'Term 2']);

        $lt1 = LevelTerm::factory()->create(['term_id' => $term1->id, 'level' => 'primary']);
        $lt2 = LevelTerm::factory()->create(['term_id' => $term2->id, 'level' => 'primary']);

        CurrentLevelTerm::create(['level' => 'primary', 'level_term_id' => $lt2->id]);

        // Attempt to go back to term 1
        $this->post(route('level-terms.switch-current', $lt1))->assertSessionHasErrors();
    }

    public function test_switch_to_term_in_different_year_is_refused(): void
    {
        $user = $this->userWithSections('primary');
        $this->grantPermissions($user, 'level_terms.manage');
        $this->actingAs($user);

        $currentYear = AcademicYear::factory()->create(['is_current' => true]);
        $otherYear = AcademicYear::factory()->create(['is_current' => false]);

        $term1 = Term::factory()->create(['academic_year_id' => $currentYear->id, 'sort_order' => 1]);
        $termOther = Term::factory()->create(['academic_year_id' => $otherYear->id, 'sort_order' => 1]);

        $lt1 = LevelTerm::factory()->create(['term_id' => $term1->id, 'level' => 'primary']);
        $ltOther = LevelTerm::factory()->create(['term_id' => $termOther->id, 'level' => 'primary']);

        CurrentLevelTerm::create(['level' => 'primary', 'level_term_id' => $lt1->id]);

        $this->post(route('level-terms.switch-current', $ltOther))->assertSessionHasErrors();
    }

    // ── OpenEditWindowAction ──────────────────────────────────────────────────

    public function test_edit_window_minutes_below_1_is_rejected(): void
    {
        $this->actingAs($this->adminUser());

        $lt = $this->makeLevelTerm('primary', 'closed', true);
        CurrentLevelTerm::create(['level' => 'primary', 'level_term_id' => $lt->id]);

        $this->post(route('level-terms.open-edit-window', $lt), ['minutes' => 0])
            ->assertSessionHasErrors('minutes');
    }

    public function test_edit_window_minutes_above_4320_is_rejected(): void
    {
        $this->actingAs($this->adminUser());

        $lt = $this->makeLevelTerm('primary', 'closed', true);
        CurrentLevelTerm::create(['level' => 'primary', 'level_term_id' => $lt->id]);

        $this->post(route('level-terms.open-edit-window', $lt), ['minutes' => 4321])
            ->assertSessionHasErrors('minutes');
    }

    public function test_open_edit_window_sets_allow_edit_and_unlock_until(): void
    {
        $this->actingAs($this->adminUser());

        $lt = $this->makeLevelTerm('primary', 'closed', true);
        CurrentLevelTerm::create(['level' => 'primary', 'level_term_id' => $lt->id]);

        $this->post(route('level-terms.open-edit-window', $lt), ['minutes' => 60])->assertRedirect();

        $lt->refresh();
        $this->assertTrue($lt->allow_edit);
        $this->assertNotNull($lt->unlock_until);
    }

    // ── ReleaseResultsAction: guard on open term ──────────────────────────────

    public function test_release_results_refused_on_open_term(): void
    {
        $user = $this->userWithSections('primary');
        $this->grantPermissions($user, 'level_terms.manage');
        $this->actingAs($user);

        $lt = $this->makeLevelTerm('primary', 'open');

        $this->post(route('level-terms.release-results', $lt))->assertSessionHasErrors();
    }

    public function test_release_results_succeeds_on_closed_term(): void
    {
        $user = $this->userWithSections('primary');
        $this->grantPermissions($user, 'level_terms.manage');
        $this->actingAs($user);

        $lt = $this->makeLevelTerm('primary', 'closed');

        $this->post(route('level-terms.release-results', $lt))->assertRedirect();

        $this->assertDatabaseHas('level_terms', ['id' => $lt->id, 'results_released' => true]);
    }

    // ── LevelTermPolicy: section-scoping edge cases ───────────────────────────

    public function test_deputy_with_early_years_section_can_manage_primary_level_term(): void
    {
        $user = $this->userWithSections('early_years');
        $this->grantPermissions($user, 'level_terms.manage');
        $this->actingAs($user);

        $lt = $this->makeLevelTerm('primary');

        $this->post(route('level-terms.close', $lt))->assertRedirect();
    }

    public function test_deputy_with_igcse_section_can_manage_secondary_level_term(): void
    {
        $user = $this->userWithSections('igcse');
        $this->grantPermissions($user, 'level_terms.manage');
        $this->actingAs($user);

        $lt = $this->makeLevelTerm('secondary');

        $this->post(route('level-terms.close', $lt))->assertRedirect();
    }
    // ── Action policy re-check ─────────────────────────────────────────────────

    public function test_action_rejects_user_without_level_terms_manage(): void
    {
        $user = User::factory()->create(); // no permissions
        $lt = $this->makeLevelTerm('primary');

        $this->expectException(AuthorizationException::class);
        (new CloseTermAction)->execute($lt, $user);
    }
}
