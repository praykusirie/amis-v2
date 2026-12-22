<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Modules\Assessment\Actions\ReleaseSectionResultsAction;
use App\Modules\Assessment\Actions\WithdrawReleaseAction;
use App\Modules\Assessment\Jobs\FreezeSectionResultsJob;
use App\Modules\Assessment\Models\NumericScore;
use App\Modules\Assessment\Models\ResultRelease;
use App\Modules\Assessment\Models\ResultSnapshot;
use App\Modules\Assessment\Support\ReleaseHold;
use App\Modules\Core\Actions\OpenTermAction;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\CurrentLevelTerm;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Subject;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use InvalidArgumentException;
use Tests\Support\MarksWorld;
use Tests\TestCase;

class ReleaseFlowTest extends TestCase
{
    use MarksWorld;
    use RefreshDatabase;

    private const MARK = 87;

    private LevelTerm $closed;

    private User $admin;

    private Subject $physics;

    private SchoolClass $igcseClass;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        $this->closed = $this->pastTerm();
        $this->admin = $this->makeUser('admin');
        $this->physics = $this->makeSubject('Physics', 'igcse');
        $this->igcseClass = $this->classOf('Year 10');
        $this->student = $this->enrolStudent($this->igcseClass);
        $this->student->update(['first_name' => 'Zelophehad', 'last_name' => 'Quarrington']);
    }

    private function section(string $code): Section
    {
        return Section::where('code', $code)->firstOrFail();
    }

    private function markResult(Student $student, bool $frozen, ?Subject $subject = null, ?LevelTerm $term = null): void
    {
        $subject ??= $this->physics;
        $term ??= $this->closed;
        NumericScore::factory()->create([
            'student_id' => $student->id, 'subject_id' => $subject->id, 'level_term_id' => $term->id,
            'scheme_component_id' => $this->componentId('endterm'), 'value' => self::MARK, 'status' => 'entered',
        ]);
        if ($frozen) {
            ResultSnapshot::factory()->create([
                'student_id' => $student->id, 'subject_id' => $subject->id, 'level_term_id' => $term->id,
                'scheme_version_id' => $this->schemeNamed('IGCSE')->versions()->orderByDesc('version')->firstOrFail()->id,
                'payload' => ['final' => self::MARK, 'grade' => 'A'],
            ]);
        }
    }

    private function release(string $code = 'igcse', ?User $by = null, ?LevelTerm $term = null): ResultRelease
    {
        return app(ReleaseSectionResultsAction::class)->execute($term ?? $this->closed, $this->section($code), $by ?? $this->admin);
    }

    public function test_r1_an_open_term_cannot_be_released(): void
    {
        $this->expectException(InvalidArgumentException::class);
        try {
            $this->release(term: $this->term);
        } finally {
            $this->assertSame(0, ResultRelease::count());
        }
    }

    public function test_r4_missing_marks_do_not_stop_a_release_and_are_counted_on_the_screen(): void
    {
        $this->markResult($this->student, true);
        $this->enrolStudent($this->igcseClass); // a pupil with no marks at all

        $this->release();
        $row = $this->screen()['sections'][0];

        $this->assertSame('released', $row['state']);
        $this->assertSame([2, 1, 1], [$row['totals']['pupils'], $row['totals']['pupils_without_marks'], $row['totals']['results']]);
    }

    public function test_a_section_with_unfrozen_results_starts_the_freeze_job_and_stays_hidden(): void
    {
        Queue::fake();
        $this->markResult($this->student, false);

        $release = $this->release();

        $this->assertSame(['freezing', 1, 0], [$release->status, $release->pupils_total, ResultRelease::visible()->count()]);
        $this->assertFalse((bool) $this->closed->fresh()->results_released, 'the term flag follows the flip, not the request');
        Queue::assertPushed(FreezeSectionResultsJob::class, 1);
    }

    public function test_unfrozen_results_of_another_section_do_not_hold_this_one_back(): void
    {
        Queue::fake();
        $this->markResult($this->student, true);
        $this->markResult($this->enrolStudent($this->classOf('Year 12', null)), false, $this->makeSubject('Maths', 'a_level'));

        $this->assertTrue($this->release('igcse')->isVisible(), 'nothing to freeze in igcse: released at once');
        $this->assertSame('freezing', $this->release('a_level')->status);
        Queue::assertPushed(FreezeSectionResultsJob::class, 1);
    }

    public function test_r5_a_section_cannot_be_released_twice_and_the_pair_is_unique(): void
    {
        $this->release();
        try {
            $this->release();
            $this->fail('A second release must be refused.');
        } catch (InvalidArgumentException) {
            $this->assertSame(1, ResultRelease::count());
        }

        $this->expectException(QueryException::class);
        ResultRelease::create(['level_term_id' => $this->closed->id, 'section_id' => $this->section('igcse')->id, 'status' => 'released']);
    }

    public function test_r28_the_term_flag_means_at_least_one_section_is_released(): void
    {
        $this->assertFalse((bool) $this->closed->fresh()->results_released);

        $igcse = $this->release('igcse');
        $aLevel = $this->release('a_level');
        $this->assertTrue((bool) $this->closed->fresh()->results_released);

        app(WithdrawReleaseAction::class)->execute($igcse, 'Checking a wrong grade', $this->admin);
        $this->assertTrue((bool) $this->closed->fresh()->results_released, 'a_level is still out');

        app(WithdrawReleaseAction::class)->execute($aLevel, 'Checking a wrong grade', $this->admin);
        $this->assertFalse((bool) $this->closed->fresh()->results_released);
    }

    public function test_releasing_one_section_leaves_another_sections_results_hidden(): void
    {
        $this->release('igcse');

        $visible = ResultRelease::visible()->where('level_term_id', $this->closed->id)->pluck('section_id')->all();
        $this->assertSame([$this->section('igcse')->id], $visible);
        $this->assertNotContains($this->section('a_level')->id, $visible);
        $this->assertNotContains($this->section('lower_secondary')->id, $visible);
    }

    public function test_r10_a_section_still_freezing_or_failed_is_not_visible_to_parents(): void
    {
        ResultRelease::factory()->freezing()->create(['level_term_id' => $this->closed->id, 'section_id' => $this->section('igcse')->id]);
        ResultRelease::factory()->create(['level_term_id' => $this->closed->id, 'section_id' => $this->section('a_level')->id, 'status' => 'failed']);

        $this->assertSame(0, ResultRelease::visible()->count());
        $this->assertFalse(ResultRelease::first()->isVisible());
    }

    public function test_r23_a_withdrawn_release_is_hidden_keeps_its_snapshots_and_can_be_released_again(): void
    {
        $this->markResult($this->student, true);
        $release = $this->release();

        app(WithdrawReleaseAction::class)->execute($release, 'Wrong grade boundary used', $this->admin);
        $this->assertSame(0, ResultRelease::visible()->count());
        $this->assertSame(1, ResultSnapshot::count(), 'nothing is deleted');

        $again = $this->release();
        $this->assertSame($release->id, $again->id);
        $this->assertSame(1, ResultRelease::visible()->count());
        $this->assertNull($again->fresh()->withdraw_reason);
    }

    public function test_a_withdrawal_needs_a_reason_of_ten_characters_and_a_release_to_withdraw(): void
    {
        $release = $this->release();

        try {
            app(WithdrawReleaseAction::class)->execute($release, 'too short', $this->admin);
            $this->fail('A short reason must be refused.');
        } catch (InvalidArgumentException) {
            $this->assertSame(1, ResultRelease::visible()->count());
        }

        app(WithdrawReleaseAction::class)->execute($release, 'Wrong grade boundary used', $this->admin);
        $this->expectException(InvalidArgumentException::class);
        app(WithdrawReleaseAction::class)->execute($release->fresh(), 'Wrong grade boundary used', $this->admin);
    }

    public function test_the_withdraw_route_checks_the_reason_and_the_section(): void
    {
        $release = $this->release();
        $other = $this->makeUser('head_of_secondary', 'a_level');
        $head = $this->makeUser('head_of_secondary', 'igcse');

        $this->actingAs($other)->post("/assessment/releases/{$release->id}/withdraw", ['reason' => 'Wrong grade boundary used'])->assertForbidden();
        $this->actingAs($head)->post("/assessment/releases/{$release->id}/withdraw", ['reason' => 'short'])->assertSessionHasErrors('reason');
        $this->assertSame(1, ResultRelease::visible()->count());

        $this->actingAs($head)->post("/assessment/releases/{$release->id}/withdraw", ['reason' => 'Wrong grade boundary used'])->assertSessionHasNoErrors();
        $this->assertSame(0, ResultRelease::visible()->count());
    }

    public function test_r7_audit_rows_hold_counts_and_ids_only(): void
    {
        $this->markResult($this->student, true);
        $release = $this->release();
        app(WithdrawReleaseAction::class)->execute($release, 'Quarrington grade of 87 looks wrong', $this->admin);

        $events = AuditEvent::whereIn('action', ['results.released', 'results.withdrawn'])->get();
        $this->assertCount(2, $events);
        $json = json_encode($events->map(fn (AuditEvent $e) => [$e->before_json, $e->after_json])->all());
        foreach (['Zelophehad', 'Quarrington', 'looks wrong', '"87"', ':87'] as $secret) {
            $this->assertStringNotContainsString($secret, $json);
        }
        $this->assertSame(1, $events->firstWhere('action', 'results.released')->after_json['results']);
        $this->assertSame(strlen('Quarrington grade of 87 looks wrong'), $events->firstWhere('action', 'results.withdrawn')->after_json['reason_length']);
    }

    public function test_r6_the_screen_holds_counts_only(): void
    {
        $this->markResult($this->student, true);
        $page = $this->actingAs($this->admin)->get("/assessment/releases?level_term={$this->closed->id}");
        $page->assertOk();
        $props = $page->viewData('page')['props'];

        $json = json_encode($props['sections']);
        $this->assertStringNotContainsString('Zelophehad', $json);
        $this->assertStringNotContainsString('Quarrington', $json);
        $this->assertSame(['class_id', 'name', 'pupils', 'pupils_with_marks', 'pupils_without_marks', 'subjects', 'results', 'frozen'], array_keys($props['sections'][0]['classes'][0]));
    }

    public function test_the_screen_lists_only_the_sections_the_person_may_release(): void
    {
        $head = $this->makeUser('head_of_secondary', 'igcse');
        $props = $this->actingAs($head)->get("/assessment/releases?level_term={$this->closed->id}")->assertOk()->viewData('page')['props'];

        $this->assertSame(['IGCSE'], array_column($props['sections'], 'name'));
    }

    public function test_r14_reopening_a_term_keeps_its_release_and_snapshots(): void
    {
        $this->markResult($this->student, true);
        $release = $this->release();
        CurrentLevelTerm::where('level', 'secondary')->update(['level_term_id' => $this->closed->id]);

        app(OpenTermAction::class)->execute($this->closed->fresh(), $this->admin);

        $this->assertSame('open', $this->closed->fresh()->status);
        $this->assertTrue($release->fresh()->isVisible());
        $this->assertSame(1, ResultSnapshot::count());
    }

    public function test_r27_the_fee_hold_hook_holds_nobody_today(): void
    {
        $this->assertSame([], app(ReleaseHold::class)->heldStudentIds($this->closed->id, [$this->student->id]));
    }

    public function test_the_release_goes_through_the_route_and_flashes_a_message(): void
    {
        $this->actingAs($this->admin)->post('/assessment/releases', ['level_term_id' => $this->closed->id, 'section_id' => $this->section('igcse')->id])
            ->assertSessionHas('message', 'Results released.');

        $this->actingAs($this->admin)->post('/assessment/releases', ['level_term_id' => $this->closed->id, 'section_id' => $this->section('igcse')->id])
            ->assertSessionHasErrors('release');
    }

    public function test_a_section_with_no_pupils_or_marks_releases_with_zero_counts(): void
    {
        $release = $this->release('a_level');

        $this->assertTrue($release->isVisible());
        $this->assertSame(0, AuditEvent::where('action', 'results.released')->firstOrFail()->after_json['results']);
    }

    public function test_a_term_reopened_and_closed_again_can_be_released_with_its_old_snapshots(): void
    {
        $this->markResult($this->student, true);
        CurrentLevelTerm::where('level', 'secondary')->update(['level_term_id' => $this->closed->id]);
        $release = $this->release();
        app(WithdrawReleaseAction::class)->execute($release, 'Checking a wrong grade', $this->admin);

        app(OpenTermAction::class)->execute($this->closed->fresh(), $this->admin);
        $this->closed->fresh()->update(['status' => 'closed', 'is_locked' => true]);

        $this->release();
        $this->assertSame([1, 1], [ResultRelease::visible()->count(), ResultSnapshot::count()]);
    }

    public function test_a_pupil_who_left_is_not_counted_on_the_screen(): void
    {
        $left = $this->enrolStudent($this->igcseClass, 'left');
        $this->markResult($left, true);

        $this->release();
        $this->assertSame(1, $this->screen()['sections'][0]['totals']['pupils'], 'the active pupil only');
    }

    /** @return array<string, mixed> */
    private function screen(): array
    {
        return $this->actingAs($this->makeUser('head_of_secondary', 'igcse'))->get("/assessment/releases?level_term={$this->closed->id}")->assertOk()->viewData('page')['props'];
    }
}
