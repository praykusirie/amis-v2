<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Modules\Assessment\Actions\CorrectResultAction;
use App\Modules\Assessment\Actions\ReleaseSectionResultsAction;
use App\Modules\Assessment\Actions\WithdrawReleaseAction;
use App\Modules\Assessment\Actions\WriteSnapshotsAction;
use App\Modules\Assessment\Models\NumericScore;
use App\Modules\Assessment\Models\ResultCorrection;
use App\Modules\Assessment\Models\ResultRelease;
use App\Modules\Assessment\Models\ResultSnapshot;
use App\Modules\Assessment\Services\CalculationService;
use App\Modules\Assessment\Services\MarkConflictException;
use App\Modules\Assessment\Services\ResolveTermScheme;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Subject;
use Exception;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\MarksWorld;
use Tests\TestCase;

/** A correction after release: a new snapshot version with a reason, the live scores in the same transaction, old versions kept. */
class CorrectionTest extends TestCase
{
    use MarksWorld;
    use RefreshDatabase;

    private const KEYS = ['cl1', 'cl2', 'cl3', 'midterm', 'endterm'];

    private User $admin;

    private LevelTerm $closed;

    private Subject $physics;

    private Student $pupil;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        $this->closed = $this->pastTerm();
        $this->admin = $this->makeUser('admin');
        $this->physics = $this->makeSubject('Physics', 'igcse');
        app(ResolveTermScheme::class)->createForTerm($this->closed, 'test');
        $this->pupil = Student::factory()->create(['first_name' => 'Zebulon', 'last_name' => 'Quixote']);
        $this->enrol($this->pupil);
        foreach (self::KEYS as $k => $key) {
            $this->score($this->pupil, $key, 50 + $k * 5);
        }
    }

    private function enrol(Student $student): void
    {
        Enrollment::factory()->create([
            'student_id' => $student->id, 'class_id' => $this->classOf('Year 10')->id, 'academic_year_id' => $this->year->id, 'status' => 'active',
        ]);
    }

    private function score(Student $student, string $key, int $value): NumericScore
    {
        return NumericScore::factory()->create(['student_id' => $student->id, 'subject_id' => $this->physics->id, 'level_term_id' => $this->closed->id,
            'scheme_component_id' => $this->componentId($key), 'value' => $value, 'status' => 'entered']);
    }

    private function release(string $code = 'igcse'): ResultRelease
    {
        return app(ReleaseSectionResultsAction::class)->execute($this->closed, Section::where('code', $code)->firstOrFail(), $this->admin);
    }

    /** @param  array<string, int>  $new  component key => new mark; the version sent is the stored one unless overridden */
    private function correct(array $new, string $reason = 'The endterm paper was marked twice by mistake.', ?User $by = null, ?Student $pupil = null, array $versions = []): ?ResultSnapshot
    {
        $pupil ??= $this->pupil;
        $cells = [];
        foreach ($new as $key => $value) {
            $componentId = $this->componentId($key);
            $stored = NumericScore::where(['student_id' => $pupil->id, 'subject_id' => $this->physics->id, 'level_term_id' => $this->closed->id, 'scheme_component_id' => $componentId])->first();
            $cells[] = ['component_id' => $componentId, 'value' => $value, 'version' => $versions[$key] ?? (int) ($stored->version ?? 0)];
        }

        return app(CorrectResultAction::class)->execute([
            'level_term_id' => $this->closed->id, 'student_id' => $pupil->id, 'subject_id' => $this->physics->id, 'reason' => $reason, 'cells' => $cells,
        ], $by ?? $this->admin);
    }

    private function frozen(): array
    {
        return app(CalculationService::class)->frozenResults($this->closed->id, [$this->pupil->id])[$this->pupil->id][$this->physics->id];
    }

    public function test_c1_a_correction_adds_a_version_keeps_the_old_one_and_stores_the_reason(): void
    {
        $this->release();
        $before = $this->frozen();

        $snapshot = $this->correct(['endterm' => 95]);

        $this->assertSame([1, 2], ResultSnapshot::where('student_id', $this->pupil->id)->orderBy('snapshot_version')->pluck('snapshot_version')->all());
        $this->assertSame($before['final'], ResultSnapshot::where('snapshot_version', 1)->firstOrFail()->payload['final'], 'version 1 is untouched');
        $row = ResultCorrection::where('result_snapshot_id', $snapshot->id)->firstOrFail();
        $this->assertSame(['The endterm paper was marked twice by mistake.', $this->admin->id], [$row->reason, $row->corrected_by]);
        $this->assertSame([['component_id' => $this->componentId('endterm'), 'label' => $row->changes[0]['label'], 'old' => 70, 'new' => 95]], $row->changes);
    }

    public function test_c2_the_live_score_changes_in_the_same_transaction_and_the_latest_version_is_what_readers_use(): void
    {
        $this->release();
        $score = NumericScore::where('scheme_component_id', $this->componentId('endterm'))->firstOrFail();

        $this->correct(['endterm' => 95]);

        $score->refresh();
        $this->assertSame([95, 2, $this->admin->id], [(int) $score->value, (int) $score->version, $score->entered_by]);
        $latest = $this->frozen();
        $this->assertSame(1, ResultSnapshot::where('snapshot_version', 2)->count());
        $this->assertSame(2, ResultSnapshot::where('student_id', $this->pupil->id)->max('snapshot_version'));
        // Parity: the newest snapshot is what the calculator computes from the live scores.
        $live = app(CalculationService::class)->liveResults($this->closed->id, [$this->pupil->id])[$this->pupil->id][$this->physics->id];
        unset($live['source'], $latest['source']);
        $this->assertEquals($live, $latest);
        // "Latest version wins" for every reader (the parent layer in 3.8d reads these two paths).
        $this->correct(['endterm' => 60], 'A second look at the script gave 60.');
        $this->assertEquals(60, $this->detail('endterm'));
        $this->assertSame($this->frozen()['final'], app(CalculationService::class)->snapshotResults([$this->pupil->id])[$this->pupil->id][$this->closed->id][$this->physics->id]['final']);
        $this->assertSame(3, ResultSnapshot::where('student_id', $this->pupil->id)->max('snapshot_version'));
        $this->assertSame($this->frozen()['final'], app(CalculationService::class)->results($this->closed->id, [$this->pupil->id])[$this->pupil->id][$this->physics->id]['final']);
    }

    private function detail(string $key): float
    {
        return (float) NumericScore::where('scheme_component_id', $this->componentId($key))->value('value');
    }

    public function test_c3_a_failure_after_the_score_update_changes_nothing(): void
    {
        $this->release();
        $this->app->bind(WriteSnapshotsAction::class, fn () => new class extends WriteSnapshotsAction
        {
            public function writeVersion(int $levelTermId, int $studentId, int $subjectId, array $result, int $version, int $createdBy): ?int
            {
                throw new Exception('disk full');
            }
        });
        $audits = AuditEvent::count();

        try {
            $this->correct(['endterm' => 95]);
            $this->fail('expected the failure');
        } catch (Exception $e) {
            $this->assertSame('disk full', $e->getMessage());
        }

        $this->assertSame(70.0, $this->detail('endterm'));
        $this->assertSame([1, 0, $audits], [ResultSnapshot::count(), ResultCorrection::count(), AuditEvent::count()]);
    }

    public function test_c4_a_double_submit_is_one_correction(): void
    {
        $this->release();

        $first = $this->correct(['endterm' => 95]);
        $second = $this->correct(['endterm' => 95], versions: ['endterm' => 1]); // the page still held version 1

        $this->assertNotNull($first);
        $this->assertNull($second);
        $this->assertSame([2, 1], [ResultSnapshot::count(), ResultCorrection::count()]);
        $this->assertSame(1, AuditEvent::where('action', 'results.corrected')->count());
    }

    public function test_c5_a_stale_version_refuses_the_whole_correction_and_returns_the_stored_cell(): void
    {
        $this->release();
        $this->correct(['endterm' => 95]); // someone else corrected first, the cell is now version 2

        try {
            $this->correct(['endterm' => 40, 'midterm' => 41], versions: ['endterm' => 1, 'midterm' => 1]);
            $this->fail('expected a conflict');
        } catch (MarkConflictException $e) {
            $this->assertSame([['student_id' => $this->pupil->id, 'component_id' => $this->componentId('endterm'), 'status' => 'conflict', 'value' => 95, 'version' => 2]], $e->cells);
        }

        $this->assertSame([95.0, 65.0, 2], [$this->detail('endterm'), $this->detail('midterm'), ResultSnapshot::count()], 'the midterm cell was not changed either');
    }

    public function test_c6_bad_input_is_refused_before_anything_is_written(): void
    {
        $this->release();
        $bad = [
            'out of range' => fn () => $this->correct(['endterm' => 101]),
            'negative' => fn () => $this->correct(['endterm' => -1]),
            'short reason' => fn () => $this->correct(['endterm' => 90], 'too short'),
            'blank reason' => fn () => $this->correct(['endterm' => 90], '          '),
        ];
        foreach ($bad as $case => $run) {
            try {
                $run();
                $this->fail("{$case} was accepted");
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
        foreach ([['component_id' => $this->componentId('endterm'), 'value' => 'abc', 'version' => 1], ['component_id' => $this->componentId('endterm'), 'value' => null, 'version' => 1]] as $cell) {
            try {
                app(CorrectResultAction::class)->execute(['level_term_id' => $this->closed->id, 'student_id' => $this->pupil->id, 'subject_id' => $this->physics->id, 'reason' => 'A reason that is long enough.', 'cells' => [$cell]], $this->admin);
                $this->fail('a non-numeric mark was accepted');
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame([70.0, 1, 0], [$this->detail('endterm'), ResultSnapshot::count(), ResultCorrection::count()]);
    }

    public function test_c7_only_a_released_section_can_be_corrected(): void
    {
        Queue::fake();
        $this->expectException(ValidationException::class);
        try {
            $this->correct(['endterm' => 95]); // nothing released yet
        } finally {
            $this->assertSame(70.0, $this->detail('endterm'));
        }
    }

    public function test_c7b_a_section_still_freezing_is_refused(): void
    {
        Queue::fake();
        $this->release(); // job held: the row is freezing
        $this->expectException(ValidationException::class);
        $this->correct(['endterm' => 95]);
    }

    public function test_c8_a_withdrawn_release_can_be_corrected_and_parents_still_see_nothing(): void
    {
        $release = $this->release();
        app(WithdrawReleaseAction::class)->execute($release, 'Marks were under review.', $this->admin);

        $snapshot = $this->correct(['endterm' => 95]);

        $this->assertSame(2, $snapshot->snapshot_version);
        $this->assertSame(0, ResultRelease::visible()->count());
        // Releasing again shows the latest version, writes no second copy of version 1.
        $this->release();
        $this->assertSame(2, ResultSnapshot::where('student_id', $this->pupil->id)->count());
        $this->assertSame(1, ResultRelease::visible()->count());
    }

    public function test_c9_the_marks_grid_is_refused_for_a_released_section_even_inside_an_edit_window(): void
    {
        $this->closed->update(['allow_edit' => true, 'unlock_until' => now()->addDay()]);
        $class = $this->classOf('Year 10');
        $post = fn () => $this->actingAs($this->admin)->postJson('/assessment/marks', [
            'level_term_id' => $this->closed->id, 'class_id' => $class->id, 'subject_id' => $this->physics->id,
            'cells' => [['student_id' => $this->pupil->id, 'component_id' => $this->componentId('endterm'), 'value' => 10, 'version' => 1]],
        ]);

        $post()->assertOk(); // before release the window lets the grid edit
        $this->release();
        $post()->assertStatus(423)->assertJsonPath('message', 'Results are released. Use a correction.');
        $this->actingAs($this->admin)->postJson('/assessment/marks/clear', [
            'level_term_id' => $this->closed->id, 'class_id' => $class->id, 'subject_id' => $this->physics->id,
            'cells' => [['student_id' => $this->pupil->id, 'component_id' => $this->componentId('endterm'), 'version' => 2]],
        ])->assertStatus(423);
        $this->assertSame(10.0, $this->detail('endterm'));
    }

    public function test_c10_reopening_the_term_never_touches_snapshots_and_the_grid_stays_shut(): void
    {
        $this->release();
        $ids = ResultSnapshot::pluck('id')->all();

        $this->closed->update(['status' => 'open']);
        $this->closed->update(['status' => 'closed', 'allow_edit' => true, 'unlock_until' => now()->addDay()]);

        $this->assertSame($ids, ResultSnapshot::pluck('id')->all());
        $this->actingAs($this->admin)->postJson('/assessment/marks', [
            'level_term_id' => $this->closed->id, 'class_id' => $this->classOf('Year 10')->id, 'subject_id' => $this->physics->id,
            'cells' => [['student_id' => $this->pupil->id, 'component_id' => $this->componentId('endterm'), 'value' => 10, 'version' => 1]],
        ])->assertStatus(423);
        $this->assertSame(70.0, $this->detail('endterm'));
    }

    public function test_c11_a_pupil_who_had_no_marks_at_release_gets_a_first_version_through_a_correction(): void
    {
        $this->release();
        $late = Student::factory()->create();
        $this->enrol($late);

        $snapshot = $this->correct(['endterm' => 64], 'Marks arrived after the release.', pupil: $late);

        $this->assertSame([1, $late->id], [$snapshot->snapshot_version, $snapshot->student_id]);
        $this->assertSame([['component_id' => $this->componentId('endterm'), 'label' => ResultCorrection::firstOrFail()->changes[0]['label'], 'old' => null, 'new' => 64]], ResultCorrection::firstOrFail()->changes);
    }

    public function test_c12_a_pupil_who_is_not_on_the_class_list_is_refused(): void
    {
        $this->release();
        $stranger = Student::factory()->create();

        $this->expectException(ValidationException::class);
        $this->correct(['endterm' => 64], pupil: $stranger);
    }

    public function test_c13_the_audit_holds_ids_and_counts_only(): void
    {
        $this->release();
        $this->correct(['endterm' => 93, 'midterm' => 97]);

        $event = AuditEvent::where('action', 'results.corrected')->firstOrFail();
        $json = json_encode([$event->before_json, $event->after_json]);
        $this->assertSame(['cells_changed', 'level_term_id', 'reason_length', 'section_id', 'snapshot_version'], collect($event->after_json)->keys()->sort()->values()->all());
        foreach (['Zebulon', 'Quixote', 'marked twice'] as $secret) {
            $this->assertStringNotContainsString($secret, $json);
        }
        $this->assertNotContains(93, array_values($event->after_json), 'no mark value');
        $this->assertSame(0, AuditEvent::where('action', 'numeric_score.updated')->count(), 'the score update writes no value-bearing audit row');
    }

    public function test_c14_the_page_finds_the_pupil_and_shows_marks_and_history(): void
    {
        $this->release();
        $this->correct(['endterm' => 95]);

        $this->actingAs($this->admin)->get('/assessment/corrections?level_term='.$this->closed->id.'&q=Quixote&student='.$this->pupil->id.'&subject='.$this->physics->id)
            ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('assessment/corrections/index')
            ->where('selected.id', $this->closed->id)
            ->has('pupils', 1)->where('pupils.0.name', 'Zebulon Quixote')
            ->where('detail.cells', fn ($cells) => collect($cells)->contains('value', 95))
            ->has('detail.history', 2)->where('detail.history.0.version', 2)->where('detail.history.0.reason', 'The endterm paper was marked twice by mistake.')
            ->where('detail.history.1.version', 1)->where('detail.history.1.reason', null));
    }

    public function test_c15_a_search_for_nobody_is_an_empty_list_and_a_teacher_gets_a_403(): void
    {
        $this->release();
        $this->actingAs($this->admin)->get('/assessment/corrections?q=Nobodyhere')->assertOk()->assertInertia(fn (Assert $p) => $p->has('pupils', 0));
        $teacher = $this->makeUser('subject_teacher', 'igcse');
        $this->actingAs($teacher)->get('/assessment/corrections')->assertForbidden();
        $this->actingAs($teacher)->post('/assessment/corrections', ['level_term_id' => $this->closed->id, 'student_id' => $this->pupil->id, 'subject_id' => $this->physics->id,
            'reason' => 'A reason that is long enough.', 'cells' => [['component_id' => $this->componentId('endterm'), 'value' => 99, 'version' => 1]]])->assertForbidden();
        $this->assertSame(70.0, $this->detail('endterm'));
    }

    public function test_c16_the_post_route_saves_a_correction_and_flashes_the_version(): void
    {
        $this->release();

        $this->actingAs($this->admin)->post('/assessment/corrections', ['level_term_id' => $this->closed->id, 'student_id' => $this->pupil->id, 'subject_id' => $this->physics->id,
            'reason' => 'The endterm paper was marked twice.', 'cells' => [['component_id' => $this->componentId('endterm'), 'value' => 95, 'version' => 1]]])
            ->assertSessionHas('message', 'Correction saved as version 2.');
        // The same request again is a resend, not an error.
        $this->actingAs($this->admin)->post('/assessment/corrections', ['level_term_id' => $this->closed->id, 'student_id' => $this->pupil->id, 'subject_id' => $this->physics->id,
            'reason' => 'The endterm paper was marked twice.', 'cells' => [['component_id' => $this->componentId('endterm'), 'value' => 95, 'version' => 1]]])
            ->assertSessionHas('message', 'Nothing to change: those marks are already saved.');
        $this->actingAs($this->admin)->post('/assessment/corrections', ['level_term_id' => $this->closed->id, 'student_id' => $this->pupil->id, 'subject_id' => $this->physics->id,
            'reason' => 'short', 'cells' => [['component_id' => $this->componentId('endterm'), 'value' => 96, 'version' => 2]]])->assertSessionHasErrors('reason');
        $this->assertSame(2, ResultSnapshot::count());
    }

    public function test_c17_an_inactive_user_is_refused_by_the_action(): void
    {
        $this->release();
        $this->admin->update(['is_active' => false]);

        $this->expectException(AuthorizationException::class);
        $this->correct(['endterm' => 95]);
    }

    public function test_c18_the_head_of_primary_corrects_a_primary_result_and_it_matches_the_calculator(): void
    {
        $primary = $this->primaryTerm();
        $primary->update(['status' => 'closed']);
        app(ResolveTermScheme::class)->createForTerm($primary, 'test');
        $maths = $this->makeSubject('Mathematics', 'primary');
        $kid = $this->enrolStudent($this->classOf('Year 3'));
        foreach (['monthly' => 70, 'midterm' => 64, 'endterm' => 58] as $key => $value) {
            NumericScore::factory()->create(['student_id' => $kid->id, 'subject_id' => $maths->id, 'level_term_id' => $primary->id,
                'scheme_component_id' => $this->componentId($key, 'Primary Numeric'), 'value' => $value, 'status' => 'entered']);
        }
        app(ReleaseSectionResultsAction::class)->execute($primary, Section::where('code', 'primary')->firstOrFail(), $this->admin);
        $head = $this->makeUser('head_of_primary', 'primary');
        $component = $this->componentId('endterm', 'Primary Numeric');

        $snapshot = app(CorrectResultAction::class)->execute([
            'level_term_id' => $primary->id, 'student_id' => $kid->id, 'subject_id' => $maths->id, 'reason' => 'Endterm was keyed against the wrong child.',
            'cells' => [['component_id' => $component, 'value' => 90, 'version' => 1]],
        ], $head);

        $this->assertSame(2, $snapshot->snapshot_version);
        $live = app(CalculationService::class)->liveResults($primary->id, [$kid->id])[$kid->id][$maths->id];
        $frozen = app(CalculationService::class)->frozenResults($primary->id, [$kid->id])[$kid->id][$maths->id];
        unset($live['source'], $frozen['source']);
        $this->assertEquals($live, $frozen);
        $this->assertSame('mean_of_available', $frozen['result_type']);
    }

    public function test_c19_an_optional_subject_the_pupil_does_not_take_is_refused(): void
    {
        $this->release();
        $art = $this->makeSubject('Art', 'igcse', true);

        $this->expectException(ValidationException::class);
        app(CorrectResultAction::class)->execute([
            'level_term_id' => $this->closed->id, 'student_id' => $this->pupil->id, 'subject_id' => $art->id, 'reason' => 'A reason that is long enough.',
            'cells' => [['component_id' => $this->componentId('endterm'), 'value' => 50, 'version' => 0]],
        ], $this->admin);
    }
}
