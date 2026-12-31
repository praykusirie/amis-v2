<?php

namespace Tests\Feature\Examinations;

use App\Modules\Core\Models\Section;
use App\Modules\Examinations\Actions\SaveWindowAction;
use App\Modules\Examinations\Models\ExaminationWindow;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ExamWorld;
use Tests\Support\MarksWorld;
use Tests\TestCase;

/** R1, R2: who opens, edits and closes a submission window, per section, and the countdown. */
class WindowsTest extends TestCase
{
    use ExamWorld;
    use MarksWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
    }

    private function body(string $section, array $over = []): array
    {
        return $over + [
            'section_id' => Section::where('code', $section)->value('id'), 'title' => 'End of term papers',
            'opens_at' => '2030-03-01T08:00', 'closes_at' => '2030-03-10T16:00',
        ];
    }

    /** @return array<string, array{string, list<string>, list<string>, list<string>}> role, own sections, may, may not */
    public static function openers(): array
    {
        $secondary = ['lower_secondary', 'igcse', 'a_level'];

        return [
            'head of primary' => ['head_of_primary', ['early_years', 'primary'], ['early_years', 'primary'], $secondary],
            'head of secondary' => ['head_of_secondary', $secondary, $secondary, ['early_years', 'primary']],
            'lower deputy' => ['deputy_lower_secondary', $secondary, ['lower_secondary'], ['igcse', 'a_level', 'primary']],
            'upper deputy' => ['deputy_upper_secondary', $secondary, ['igcse', 'a_level'], ['lower_secondary', 'primary']],
            'admin' => ['admin', [], ['early_years', 'primary', ...$secondary], []],
            'super admin' => ['super_admin', [], ['primary', 'a_level'], []],
        ];
    }

    #[DataProvider('openers')]
    public function test_each_leader_opens_windows_only_inside_their_scope(string $role, array $own, array $may, array $mayNot): void
    {
        $user = $this->makeUser($role, ...$own);

        foreach ($may as $section) {
            $this->actingAs($user)->post(route('exams.windows.store'), $this->body($section))->assertSessionHasNoErrors()->assertRedirect();
        }
        foreach ($mayNot as $section) {
            $this->actingAs($user)->post(route('exams.windows.store'), $this->body($section))->assertNotFound();
        }

        $this->assertSame(count($may), ExaminationWindow::count());
    }

    public function test_a_window_of_another_section_is_404_to_edit_and_close_and_is_not_listed(): void
    {
        $window = $this->windowFor('primary');
        $head = $this->makeUser('head_of_secondary', 'igcse');

        $this->actingAs($head)->get(route('exams.windows.edit', $window))->assertNotFound();
        $this->actingAs($head)->put(route('exams.windows.update', $window), $this->body('primary'))->assertNotFound();
        $this->actingAs($head)->post(route('exams.windows.close', $window))->assertNotFound();
        $this->actingAs($head)->put(route('exams.windows.update', $window), [])->assertNotFound();
        $this->actingAs($head)->get(route('exams.windows.index'))->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('examinations/windows')->where('windows', []));
        $this->assertSame('open', $window->refresh()->status);
    }

    public function test_teachers_office_roles_and_parents_cannot_manage_windows(): void
    {
        $window = $this->windowFor('primary');
        foreach (['homeroom_teacher', 'assistant_teacher', 'subject_teacher', 'exam_reviewer', 'print_coordinator', 'admission_officer', 'accountant', 'parent'] as $role) {
            $user = $this->makeUser($role, 'primary');
            $this->actingAs($user)->get(route('exams.windows.index'))->assertForbidden();
            $this->actingAs($user)->post(route('exams.windows.store'), $this->body('primary'))->assertForbidden();
            $this->actingAs($user)->post(route('exams.windows.close', $window))->assertForbidden();
        }
    }

    public function test_the_action_itself_refuses_a_section_outside_the_scope(): void
    {
        $this->expectException(AuthorizationException::class);
        app(SaveWindowAction::class)->execute($this->makeUser('head_of_secondary', 'igcse'), [
            'section_id' => Section::where('code', 'primary')->value('id'), 'title' => 'x', 'opens_at' => '2030-01-01T08:00', 'closes_at' => '2030-01-02T08:00',
        ]);
    }

    public function test_times_are_school_time_the_term_is_the_current_one_and_the_audit_holds_ids_only(): void
    {
        $head = $this->makeUser('head_of_secondary', 'igcse');
        $this->actingAs($head)->post(route('exams.windows.store'), $this->body('igcse', ['title' => 'Secret window']))->assertSessionHasNoErrors();

        $window = ExaminationWindow::firstOrFail();
        // 08:00 in Dar es Salaam is 05:00 UTC.
        $this->assertSame('2030-03-01 05:00:00', $window->opens_at->format('Y-m-d H:i:s'));
        $this->assertSame([$this->term->term_id, $this->year->id, 'open', $head->id], [$window->term_id, $window->academic_year_id, $window->status, $window->created_by]);
        $row = DB::table('audit_events')->where('action', 'examinations.window_saved')->first();
        $this->assertStringNotContainsString('Secret', (string) json_encode($row));
    }

    public function test_closing_before_opening_is_refused(): void
    {
        $this->actingAs($this->makeUser('admin'))->post(route('exams.windows.store'), $this->body('igcse', ['closes_at' => '2030-02-01T08:00']))
            ->assertSessionHasErrors('closes_at');
    }

    public function test_a_leader_edits_and_closes_a_window_and_the_countdown_is_shown(): void
    {
        Carbon::setTestNow('2030-03-07 09:00:00');
        $head = $this->makeUser('head_of_secondary', 'igcse');
        $window = $this->windowFor('igcse', ['opens_at' => '2030-03-01 05:00:00', 'closes_at' => '2030-03-10 09:00:00']);

        $this->actingAs($head)->get(route('exams.windows.index'))
            ->assertInertia(fn (AssertableInertia $p) => $p->where('windows.0.state', 'open')->where('windows.0.countdown', 'Closes in 3 days'));
        $this->actingAs($head)->put(route('exams.windows.update', $window), $this->body('igcse', ['title' => 'Renamed']))->assertSessionHasNoErrors();
        $this->actingAs($head)->post(route('exams.windows.close', $window))->assertRedirect();

        $this->assertSame(['Renamed', 'closed'], [$window->refresh()->title, $window->status]);
        // Saving without a status keeps it closed.
        $this->actingAs($head)->put(route('exams.windows.update', $window), $this->body('igcse'))->assertSessionHasNoErrors();
        $this->assertSame('closed', $window->refresh()->status);
        $this->assertFalse($window->accepting());
    }
}
