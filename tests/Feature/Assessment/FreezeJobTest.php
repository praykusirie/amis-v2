<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Modules\Assessment\Actions\ReleaseSectionResultsAction;
use App\Modules\Assessment\Actions\RetryFreezeAction;
use App\Modules\Assessment\Actions\WithdrawReleaseAction;
use App\Modules\Assessment\Actions\WriteSnapshotsAction;
use App\Modules\Assessment\Jobs\FreezeSectionResultsJob;
use App\Modules\Assessment\Models\NumericScore;
use App\Modules\Assessment\Models\ResultRelease;
use App\Modules\Assessment\Models\ResultSnapshot;
use App\Modules\Assessment\Models\SchemeComponent;
use App\Modules\Assessment\Services\CalculationService;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Subject;
use Exception;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Support\MarksWorld;
use Tests\TestCase;

class FreezeJobTest extends TestCase
{
    use MarksWorld;
    use RefreshDatabase;

    private User $admin;

    private LevelTerm $closed;

    private Subject $physics;

    private Subject $chemistry;

    private SchoolClass $class;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        $this->closed = $this->pastTerm();
        $this->admin = $this->makeUser('admin');
        $this->physics = $this->makeSubject('Physics', 'igcse');
        $this->chemistry = $this->makeSubject('Chemistry', 'igcse');
        $this->class = $this->classOf('Year 10');
    }

    /** @return list<Student> */
    private function pupils(int $n, array $names = []): array
    {
        $students = [];
        $rows = [];
        foreach (range(1, $n) as $i) {
            $student = $this->enrolStudent($this->class);
            if ($i === 1 && $names !== []) {
                $student->update($names);
            }
            $students[] = $student;
            foreach ([$this->physics, $this->chemistry] as $subject) {
                foreach (['cl1', 'cl2', 'cl3', 'midterm', 'endterm'] as $k => $key) {
                    $rows[] = ['student_id' => $student->id, 'subject_id' => $subject->id, 'level_term_id' => $this->closed->id,
                        'scheme_component_id' => $this->componentId($key), 'value' => 40 + (($i * 7 + $k * 11) % 60), 'status' => 'entered', 'version' => 1,
                        'created_at' => now(), 'updated_at' => now()];
                }
            }
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('numeric_scores')->insert($chunk);
        }

        return $students;
    }

    private function release(string $code = 'igcse'): ResultRelease
    {
        return app(ReleaseSectionResultsAction::class)->execute($this->closed, Section::where('code', $code)->firstOrFail(), $this->admin);
    }

    private function runJob(ResultRelease $release, int $budget = FreezeSectionResultsJob::BUDGET_SECONDS, int $after = 0): void
    {
        app()->call([new FreezeSectionResultsJob($release->id, $after, $budget), 'handle']);
    }

    /** @param  list<Student>  $students @return array<int, array<int, array<string, mixed>>> */
    private function computed(array $students): array
    {
        return app(CalculationService::class)->results($this->closed->id, array_map(fn (Student $s) => $s->id, $students));
    }

    private function strip(array $results): array
    {
        foreach ($results as &$subjects) {
            foreach ($subjects as &$result) {
                unset($result['source']);
            }
        }

        return $results;
    }

    public function test_the_release_freezes_every_result_and_flips_once_at_the_end(): void
    {
        $students = $this->pupils(3);
        $before = $this->computed($students);

        $release = $this->release()->refresh();

        $this->assertSame(['released', 6, 3, 3], [$release->status, ResultSnapshot::count(), $release->pupils_total, $release->pupils_done]);
        $this->assertTrue($release->isVisible());
        $this->assertTrue((bool) $this->closed->fresh()->results_released);
        $this->assertEquals($this->strip($before), $this->strip(app(CalculationService::class)->frozenResults($this->closed->id, array_map(fn (Student $s) => $s->id, $students))));
    }

    public function test_snapshots_equal_the_calculation_service_for_the_same_marks_secondary_and_primary(): void
    {
        $students = $this->pupils(4);
        $this->assertEquals(
            $this->strip($this->computed($students)),
            $this->strip((function () use ($students) {
                $this->release();

                return app(CalculationService::class)->frozenResults($this->closed->id, array_map(fn (Student $s) => $s->id, $students));
            })()),
        );

        $primary = $this->primaryTerm();
        $primary->update(['status' => 'closed']);
        $class = $this->classOf('Year 3');
        $maths = $this->makeSubject('Mathematics', 'primary');
        $kids = [];
        foreach ([70, 88, 53] as $i => $value) {
            $kid = $this->enrolStudent($class);
            $kids[] = $kid;
            foreach (['monthly', 'midterm', 'endterm'] as $k => $key) {
                NumericScore::factory()->create(['student_id' => $kid->id, 'subject_id' => $maths->id, 'level_term_id' => $primary->id,
                    'scheme_component_id' => $this->componentId($key, 'Primary Numeric'), 'value' => $value - $k * 3 + $i, 'status' => 'entered']);
            }
        }
        $ids = array_map(fn (Student $s) => $s->id, $kids);
        $live = app(CalculationService::class)->results($primary->id, $ids);

        app(ReleaseSectionResultsAction::class)->execute($primary, Section::where('code', 'primary')->firstOrFail(), $this->admin);

        $frozen = app(CalculationService::class)->frozenResults($primary->id, $ids);
        $this->assertEquals($this->strip($live), $this->strip($frozen));
        $this->assertSame('mean_of_available', $frozen[$ids[0]][$maths->id]['result_type']);
    }

    public function test_an_interrupted_run_resumes_without_duplicates_and_parents_see_nothing_until_the_flip(): void
    {
        Queue::fake();
        $this->pupils(120);

        $release = $this->release();
        $this->assertSame('freezing', $release->status);

        $this->runJob($release, budget: 0);
        $this->assertSame(100, ResultSnapshot::count(), 'one chunk of 50 pupils x 2 subjects');
        $this->assertSame(['freezing', 0, false], [$release->fresh()->status, ResultRelease::visible()->count(), (bool) $this->closed->fresh()->results_released], 'half frozen is invisible');
        Queue::assertPushed(FreezeSectionResultsJob::class, 2);

        // The queued continuation is lost (a crash): a fresh job from the start finishes the section.
        $this->runJob($release);

        $this->assertSame(240, ResultSnapshot::count());
        $this->assertSame(240, ResultSnapshot::select('student_id', 'subject_id')->distinct()->get()->count(), 'no pair twice');
        $row = $release->fresh();
        $this->assertSame(['released', 120, 120, 240], [$row->status, $row->pupils_total, $row->pupils_done, $row->snapshots_written]);
        $this->assertSame(1, ResultRelease::visible()->count());
    }

    public function test_a_rerun_changes_nothing(): void
    {
        $this->pupils(3);
        $release = $this->release();
        $state = fn () => [ResultSnapshot::orderBy('id')->get()->toArray(), $release->fresh()->toArray(), LevelTerm::find($this->closed->id)->toArray()];
        $before = $state();

        $this->runJob($release);
        $this->runJob($release, after: 1);

        $this->assertSame($before, $state());
    }

    public function test_two_jobs_for_one_section_write_each_pair_once_and_flip_once(): void
    {
        Queue::fake();
        $students = $this->pupils(60);
        $results = $this->computed($students);
        $release = $this->release();

        $this->runJob($release);
        $this->runJob($release); // the second job finds nothing to do

        $this->assertSame(120, ResultSnapshot::count());
        $this->assertSame(1, AuditEvent::where('action', 'results.released')->count());

        // Two writers racing on one pair: the unique key and insertOrIgnore make the second a no-op.
        DB::table('result_snapshots')->delete();
        $first = app(WriteSnapshotsAction::class)->write($this->closed->id, $results, null);
        $second = app(WriteSnapshotsAction::class)->write($this->closed->id, $results, null);
        $this->assertSame([120, 0], [$first['written'], $second['written']]);

        // Results read after freezing come back as snapshots: the writer counts them as existing and writes nothing.
        $third = app(WriteSnapshotsAction::class)->write($this->closed->id, $this->computed($students), null);
        $this->assertSame([0, 120], [$third['written'], $third['existing']]);
    }

    public function test_a_job_on_a_released_or_withdrawn_release_writes_nothing(): void
    {
        Queue::fake();
        $this->pupils(2);
        $release = $this->release();
        $this->runJob($release);
        app(WithdrawReleaseAction::class)->execute($release, 'Checking a wrong grade', $this->admin);
        $this->pupils(1); // a late pupil with unfrozen results
        $count = ResultSnapshot::count();

        $this->runJob($release);

        $this->assertSame($count, ResultSnapshot::count());
    }

    public function test_a_withdrawal_during_the_freeze_stops_the_job_and_never_flips(): void
    {
        Queue::fake();
        $this->pupils(60);
        $release = $this->release();
        $this->runJob($release, budget: 0);
        app(WithdrawReleaseAction::class)->execute($release, 'Checking a wrong grade', $this->admin);

        $this->runJob($release);

        $row = $release->fresh();
        $this->assertSame(['freezing', 0], [$row->status, ResultRelease::visible()->count()]);
        $this->assertSame(100, ResultSnapshot::count());
        $this->assertFalse((bool) $this->closed->fresh()->results_released);
    }

    public function test_a_withdrawn_release_released_again_writes_only_what_is_new(): void
    {
        Queue::fake();
        $this->pupils(3);
        $release = $this->release();
        $this->runJob($release);
        app(WithdrawReleaseAction::class)->execute($release, 'Checking a wrong grade', $this->admin);
        $old = ResultSnapshot::orderBy('id')->pluck('id')->all();
        $late = $this->pupils(1)[0];

        $again = $this->release();
        $this->runJob($again);

        $this->assertSame($release->id, $again->id);
        $this->assertSame(8, ResultSnapshot::count());
        $this->assertSame($old, ResultSnapshot::orderBy('id')->limit(6)->pluck('id')->all(), 'old snapshots untouched');
        $this->assertTrue($release->fresh()->isVisible());
        $this->assertSame(2, ResultSnapshot::where('student_id', $late->id)->count());
    }

    public function test_a_pair_that_cannot_be_frozen_is_counted_not_written_and_the_job_still_ends(): void
    {
        Queue::fake();
        [$student] = $this->pupils(1);
        // A second scheme version under one subject: the result is flagged mixed, never frozen.
        NumericScore::where('student_id', $student->id)->where('subject_id', $this->chemistry->id)->delete();
        NumericScore::factory()->create(['student_id' => $student->id, 'subject_id' => $this->chemistry->id, 'level_term_id' => $this->closed->id, 'scheme_component_id' => $this->componentId('endterm'), 'value' => 60, 'status' => 'entered']);
        NumericScore::factory()->create(['student_id' => $student->id, 'subject_id' => $this->chemistry->id, 'level_term_id' => $this->closed->id, 'scheme_component_id' => SchemeComponent::where('scheme_version_id', '!=', SchemeComponent::find($this->componentId('endterm'))->scheme_version_id)->value('id'), 'value' => 60, 'status' => 'entered']);

        $release = $this->release();
        $this->runJob($release);

        $row = $release->fresh();
        $this->assertSame(['released', 1, 0], [$row->status, $row->skipped_not_calculable, ResultSnapshot::where('subject_id', $this->chemistry->id)->count()]);
        $this->assertSame(1, ResultSnapshot::count(), 'physics frozen, chemistry not');
    }

    public function test_the_term_1_import_and_the_release_make_snapshots_of_one_shape(): void
    {
        Queue::fake();
        [$imported, $released] = $this->pupils(2);
        $results = $this->computed([$imported]);
        app(WriteSnapshotsAction::class)->write($this->closed->id, $results, null); // what Term1FreezeStep does

        $this->runJob($this->release());

        $a = ResultSnapshot::where('student_id', $imported->id)->where('subject_id', $this->physics->id)->firstOrFail();
        $b = ResultSnapshot::where('student_id', $released->id)->where('subject_id', $this->physics->id)->firstOrFail();
        $this->assertSame([null, $this->admin->id], [$a->created_by, $b->created_by]);
        $this->assertSame([1, 1], [$a->snapshot_version, $b->snapshot_version]);
        $this->assertSame([$a->result_type, array_keys($a->payload)], [$b->result_type, array_keys($b->payload)]);
        $this->assertSame(
            array_keys(app(CalculationService::class)->frozenResults($this->closed->id, [$imported->id])[$imported->id][$this->physics->id]),
            array_keys(app(CalculationService::class)->frozenResults($this->closed->id, [$released->id])[$released->id][$this->physics->id]),
        );
        $this->assertSame(1, ResultRelease::visible()->count());
    }

    public function test_only_the_writer_inserts_snapshots(): void
    {
        $offenders = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path()));
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php' || str_ends_with($file->getFilename(), 'WriteSnapshotsAction.php')) {
                continue;
            }
            if (preg_match('/table\(.result_snapshots.\)|ResultSnapshot::(create|insert|upsert|forceCreate|firstOrCreate|updateOrCreate)|new ResultSnapshot/', file_get_contents($file->getPathname()))) {
                $offenders[] = $file->getFilename();
            }
        }

        $this->assertSame([], $offenders);
        $this->assertStringContainsString('WriteSnapshotsAction', file_get_contents(app_path('Modules/Legacy/Steps/Term1FreezeStep.php')));
    }

    public function test_a_failed_job_sets_failed_and_audits_without_the_error_text_then_retry_restarts_it(): void
    {
        Queue::fake();
        $this->pupils(2, ['first_name' => 'Zelophehad', 'last_name' => 'Quarrington']);
        $release = $this->release();

        (new FreezeSectionResultsJob($release->id))->failed(new Exception('Quarrington scored 87'));

        $this->assertSame('failed', $release->fresh()->status);
        $this->assertSame(0, ResultRelease::visible()->count());
        $this->assertStringNotContainsString('Quarrington', json_encode(AuditEvent::where('action', 'results.freeze_failed')->get()->toArray()));

        app(RetryFreezeAction::class)->execute($release->fresh(), $this->admin);
        $this->assertSame('freezing', $release->fresh()->status);
        $this->runJob($release);
        $this->assertTrue($release->fresh()->isVisible());
    }

    public function test_retry_is_for_failed_or_stale_freezes_with_release_rights_only(): void
    {
        Queue::fake();
        $this->pupils(1);
        $release = $this->release();
        $other = $this->makeUser('head_of_secondary', 'a_level');
        $head = $this->makeUser('head_of_secondary', 'igcse');

        $this->actingAs($head)->post("/assessment/releases/{$release->id}/retry")->assertSessionHasErrors('release');
        $release->update(['status' => 'failed']);
        $this->actingAs($other)->post("/assessment/releases/{$release->id}/retry")->assertForbidden();
        $this->actingAs($head)->post("/assessment/releases/{$release->id}/retry")->assertSessionHas('message');
        $this->assertSame('freezing', $release->fresh()->status);

        DB::table('result_releases')->where('id', $release->id)->update(['updated_at' => now()->subMinutes(11)]);
        $this->assertTrue(RetryFreezeAction::canRetry($release->fresh()));
    }

    public function test_the_screen_shows_progress_a_failure_and_who_may_retry(): void
    {
        Queue::fake();
        $this->pupils(60);
        $release = $this->release();
        $this->runJob($release, budget: 0);

        $head = $this->makeUser('head_of_secondary', 'igcse');
        $row = fn () => $this->actingAs($head)->get("/assessment/releases?level_term={$this->closed->id}")->assertOk()->viewData('page')['props']['sections'][0];
        $this->assertSame(['freezing', 60, 50, false], [$row()['state'], $row()['progress']['total'], $row()['progress']['done'], $row()['can_retry']]);

        $release->update(['status' => 'failed']);
        $this->assertSame(['failed', true], [$row()['state'], $row()['can_retry']]);
    }

    public function test_audit_rows_of_the_whole_flow_hold_no_names_or_marks(): void
    {
        Queue::fake();
        $this->pupils(2, ['first_name' => 'Zelophehad', 'last_name' => 'Quarrington']);
        $release = $this->release();
        $this->runJob($release);
        app(WithdrawReleaseAction::class)->execute($release, 'Quarrington grade of 87 looks wrong', $this->admin);

        $json = json_encode(AuditEvent::whereIn('action', ['results.release_requested', 'results.released', 'results.withdrawn'])->get()->map(fn (AuditEvent $e) => [$e->before_json, $e->after_json])->all());
        foreach (['Zelophehad', 'Quarrington', 'looks wrong'] as $secret) {
            $this->assertStringNotContainsString($secret, $json);
        }
        $this->assertSame(1, AuditEvent::where('action', 'results.release_requested')->count());
    }

    public function test_700_pupils_freeze_in_chunks_with_a_constant_number_of_queries_per_chunk(): void
    {
        Queue::fake();
        $this->pupils(700);
        $release = $this->release();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->runJob($release);
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $row = $release->fresh();
        $this->assertSame(['released', 1400, 700], [$row->status, ResultSnapshot::count(), $row->pupils_done]);
        $chunks = (int) ceil(700 / FreezeSectionResultsJob::CHUNK);
        // About 15 queries a chunk (pupils, the calculation's own loads, the insert, the progress, the locks); anything per pupil would be 700 or more.
        $this->assertLessThan($chunks * 18 + 20, $queries, "{$queries} queries for {$chunks} chunks");
    }
}
