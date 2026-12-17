<?php

namespace Tests\Feature\Core;

use App\Models\User;
use App\Modules\Core\Actions\OpenEditWindowAction;
use App\Modules\Core\Actions\SetAssessmentPeriodAction;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\CurrentLevelTerm;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Term;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SectionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class TermLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private AcademicYear $year;

    /** @var array<string, LevelTerm> */
    private array $primary;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->seed([SectionSeeder::class, RolesAndPermissionsSeeder::class]);
        $this->year = AcademicYear::factory()->current()->create();
        foreach (['past' => 1, 'current' => 2, 'future' => 3] as $name => $sort) {
            $term = Term::factory()->create(['academic_year_id' => $this->year->id, 'name' => "Term {$sort}", 'sort_order' => $sort]);
            $this->primary[$name] = LevelTerm::factory()->closed()->create(['term_id' => $term->id, 'level' => 'primary']);
        }
        CurrentLevelTerm::create(['level' => 'primary', 'level_term_id' => $this->primary['current']->id]);
    }

    private function user(string $role, string ...$sections): User
    {
        $user = User::factory()->withConfirmedTwoFactor()->create();
        $user->assignRole($role);
        $user->sections()->sync(Section::whereIn('code', $sections)->pluck('id'));

        return $user;
    }

    private function send(User $actor, string $route, string $which, array $data = [])
    {
        return $this->actingAs($actor)->post(route("level-terms.{$route}", $this->primary[$which]), $data);
    }

    public function test_only_admin_and_super_admin_open_and_close_a_window(): void
    {
        $refused = [$this->user('head_of_primary', 'primary'), $this->user('deputy_lower_secondary', 'primary'), $this->user('subject_teacher', 'primary')];
        // A direct grant must not be enough either.
        $refused[2]->givePermissionTo('level_terms.manage');
        foreach ($refused as $actor) {
            $this->send($actor, 'open-edit-window', 'current', ['minutes' => 60])->assertForbidden();
            $this->send($actor, 'close-edit-window', 'current')->assertForbidden();
        }
        $this->assertNull($this->primary['current']->fresh()->unlock_until);

        $this->travelTo('2026-12-17 12:00:00.750000');
        foreach (['admin' => 60, 'super_admin' => 120] as $role => $minutes) {
            $this->send($this->user($role), 'open-edit-window', 'current', ['minutes' => $minutes])->assertSessionHasNoErrors()->assertSessionHas('message');
        }
        // Whole seconds, UTC; opening again replaced the end time.
        $this->assertSame('2026-12-17 14:00:00', $this->primary['current']->fresh()->unlock_until->format('Y-m-d H:i:s'));
        $this->assertDatabaseHas('audit_events', ['action' => 'open_edit_window', 'entity_id' => (string) $this->primary['current']->id]);
    }

    public function test_the_action_checks_the_role_itself(): void
    {
        $this->expectException(AuthorizationException::class);
        app(OpenEditWindowAction::class)->execute($this->primary['current'], 60, $this->user('head_of_primary', 'primary'));
    }

    public function test_a_deactivated_admin_cannot_open_a_window(): void
    {
        $admin = $this->user('admin');
        $admin->update(['is_active' => false]);

        $this->expectException(AuthorizationException::class);
        app(OpenEditWindowAction::class)->execute($this->primary['current'], 60, $admin);
    }

    public function test_a_window_needs_a_closed_current_or_past_term_and_sane_minutes(): void
    {
        $admin = $this->user('admin');

        $this->send($admin, 'open-edit-window', 'past', ['minutes' => 1])->assertSessionHasNoErrors();
        $this->send($admin, 'open-edit-window', 'future', ['minutes' => 60])->assertSessionHasErrors('minutes');
        foreach ([0, 4321, '60abc', null] as $minutes) {
            $this->send($admin, 'open-edit-window', 'current', ['minutes' => $minutes])->assertSessionHasErrors('minutes');
        }
        $this->primary['current']->update(['status' => 'open']);
        $this->send($admin, 'open-edit-window', 'current', ['minutes' => 60])->assertSessionHasErrors('minutes');
        $this->assertNull($this->primary['current']->fresh()->unlock_until);
    }

    public function test_only_admin_reopens_and_only_the_current_term(): void
    {
        $this->send($this->user('head_of_primary', 'primary'), 'open', 'current')->assertForbidden();

        $admin = $this->user('admin');
        foreach (['past', 'future'] as $which) {
            $this->send($admin, 'open', $which)->assertSessionHasErrors('level_term');
            $this->assertSame('closed', $this->primary[$which]->fresh()->status);
        }
        $this->send($admin, 'open', 'current')->assertSessionHasNoErrors();
        $this->assertSame('open', $this->primary['current']->fresh()->status);
    }

    public function test_heads_still_close_an_open_term(): void
    {
        $this->primary['current']->update(['status' => 'open']);
        $this->send($this->user('head_of_primary', 'primary'), 'close', 'current')->assertSessionHasNoErrors();

        $this->assertSame('closed', $this->primary['current']->fresh()->status);
    }

    public function test_closing_an_already_closed_term_cannot_end_an_admins_window(): void
    {
        $this->send($this->user('admin'), 'open-edit-window', 'past', ['minutes' => 60]);
        $this->send($this->user('head_of_primary', 'primary'), 'close', 'past')->assertSessionHasErrors('level_term');

        $this->assertNotNull($this->primary['past']->fresh()->unlock_until);
    }

    public function test_the_current_year_cannot_be_set_current_again(): void
    {
        LevelTerm::factory()->create(['term_id' => $this->primary['past']->term_id, 'level' => 'secondary']);

        $this->actingAs($this->user('admin'))->post(route('academic-years.set-current', $this->year))->assertSessionHasErrors();

        $this->assertSame($this->primary['current']->id, CurrentLevelTerm::where('level', 'primary')->value('level_term_id'));
    }

    public function test_a_new_year_ends_windows_left_on_the_old_one(): void
    {
        $next = AcademicYear::factory()->create([
            'start_date' => $this->year->start_date->addYear(), 'end_date' => $this->year->end_date->addYear(),
        ]);
        $term = Term::factory()->create(['academic_year_id' => $next->id, 'sort_order' => 1]);
        foreach (['primary', 'secondary'] as $level) {
            LevelTerm::factory()->create(['term_id' => $term->id, 'level' => $level]);
        }
        $this->send($this->user('admin'), 'open-edit-window', 'current', ['minutes' => 60]);

        $this->actingAs($this->user('admin'))->post(route('academic-years.set-current', $next))->assertSessionHasNoErrors();

        $this->assertNull($this->primary['current']->fresh()->unlock_until);
    }

    public function test_who_sets_the_primary_period(): void
    {
        foreach ([$this->user('head_of_secondary', 'igcse'), $this->user('deputy_lower_secondary', 'primary'), $this->user('subject_teacher', 'primary')] as $actor) {
            $this->send($actor, 'assessment-period', 'current', ['period' => 'endterm'])->assertForbidden();
        }
        foreach (['admin', 'super_admin', 'head_of_primary'] as $role) {
            $this->send($this->user($role, 'primary'), 'assessment-period', 'current', ['period' => 'midterm'])->assertSessionHasNoErrors();
        }
        $this->assertSame('midterm', $this->primary['current']->fresh()->current_assessment);
        $this->assertDatabaseHas('audit_events', ['action' => 'set_assessment_period', 'entity_id' => (string) $this->primary['current']->id]);

        $this->send($this->user('admin'), 'assessment-period', 'current', ['period' => 'final'])->assertSessionHasErrors('period');

        $secondary = LevelTerm::factory()->create(['term_id' => $this->primary['current']->term_id, 'level' => 'secondary']);
        $this->actingAs($this->user('admin'))->post(route('level-terms.assessment-period', $secondary), ['period' => 'midterm'])->assertForbidden();
    }

    public function test_head_of_primary_sets_the_period_on_the_current_term_only(): void
    {
        $head = $this->user('head_of_primary', 'primary');
        foreach (['past', 'future'] as $which) {
            $this->send($head, 'assessment-period', $which, ['period' => 'endterm'])->assertForbidden();
            $this->assertNull($this->primary[$which]->fresh()->current_assessment);
        }
        foreach (['admin' => 'past', 'super_admin' => 'future'] as $role => $which) {
            $this->send($this->user($role), 'assessment-period', $which, ['period' => 'endterm'])->assertSessionHasNoErrors();
            $this->assertSame('endterm', $this->primary[$which]->fresh()->current_assessment);
        }

        $flags = fn (User $actor) => collect($this->actingAs($actor)->get(route('academic-years.show', $this->year))->viewData('page')['props']['academicYear']['terms'])
            ->pluck('level_terms.0')->pluck('can_set_period')->all();
        // Terms in order: past, current, future.
        $this->assertSame([false, true, false], $flags($head));
        $this->assertSame([true, true, true], $flags($this->user('admin')));

        $this->expectException(AuthorizationException::class);
        app(SetAssessmentPeriodAction::class)->execute($this->primary['past'], 'monthly', $head);
    }

    public function test_the_year_page_says_what_each_person_can_do_and_drops_expired_windows(): void
    {
        $this->travelTo('2026-12-17 12:00:00');
        $this->send($this->user('admin'), 'open-edit-window', 'current', ['minutes' => 60]);
        $flags = function (User $actor): array {
            $terms = $this->actingAs($actor)->get(route('academic-years.show', $this->year))->viewData('page')['props']['academicYear']['terms'];

            return collect($terms)->pluck('level_terms.0')->keyBy('id')->all();
        };
        $current = $this->primary['current']->id;

        $admin = $flags($this->user('admin'));
        $this->assertSame([true, true, true, true], [$admin[$current]['edit_window_open'], $admin[$current]['can_reopen'], $admin[$current]['can_window'], $admin[$current]['can_set_period']]);
        $this->assertFalse($admin[$this->primary['past']->id]['can_reopen']);
        $this->assertTrue($admin[$this->primary['past']->id]['can_window']);
        $this->assertFalse($admin[$this->primary['future']->id]['can_window']);

        $head = $flags($this->user('head_of_primary', 'primary'))[$current];
        $this->assertSame([false, false, true], [$head['can_reopen'], $head['can_window'], $head['can_set_period']]);

        $this->travelTo('2026-12-17 13:00:00');
        $this->assertFalse($flags($this->user('admin'))[$current]['edit_window_open']);
    }
}
