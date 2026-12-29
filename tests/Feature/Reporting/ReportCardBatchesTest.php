<?php

namespace Tests\Feature\Reporting;

use App\Models\User;
use App\Modules\Assessment\Models\NumericScore;
use App\Modules\Assessment\Models\ReportComment;
use App\Modules\Assessment\Services\ResolveTermScheme;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\Student;
use App\Modules\Reporting\Actions\BuildBatchZipAction;
use App\Modules\Reporting\Actions\GenerateReportCardAction;
use App\Modules\Reporting\Actions\StartClassBatchAction;
use App\Modules\Reporting\Actions\StoreReportAssetAction;
use App\Modules\Reporting\Jobs\GenerateClassReportCardsJob;
use App\Modules\Reporting\Jobs\RenderReportCardJob;
use App\Modules\Reporting\Models\ReportCard;
use App\Modules\Reporting\Models\ReportCardBatch;
use App\Modules\Reporting\Models\ReportCardTerm;
use App\Modules\Reporting\Models\ReportTemplate;
use App\Modules\Reporting\Support\CardDataBuilder;
use App\Modules\Reporting\Support\CardPdf;
use Database\Seeders\ReportingSeeder;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ReportsWorld;
use Tests\TestCase;

/** 4c-R14 to R20 and the access, audit, purge, throttle and lock rules for class generation. The queue is faked: each test runs the job chunks by hand. */
class ReportCardBatchesTest extends TestCase
{
    use RefreshDatabase;
    use ReportsWorld;

    private User $admin;

    private SchoolClass $class;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        $this->seed(ReportingSeeder::class);
        Storage::fake('private');
        Queue::fake();
        $this->openCards();
        app(ResolveTermScheme::class)->createForTerm($this->term, 'test');
        $this->admin = $this->makeUser('admin');
        $this->class = $this->classOf('Year 10');
    }

    /** @return list<Student> pupils of Year 10 who each have marks in one subject */
    private function pupils(int $n, bool $marks = true): array
    {
        $physics = $this->makeSubject('Physics');
        $out = [];
        for ($i = 1; $i <= $n; $i++) {
            $s = $this->enrolStudent($this->class);
            $s->update(['first_name' => "Pupil{$i}", 'last_name' => "Test{$i}"]);
            if ($marks) {
                $this->allMarks($s, $physics, 70 + $i);
            }
            $out[] = $s;
        }

        return $out;
    }

    private function start(?User $by = null, ?SchoolClass $class = null): ReportCardBatch
    {
        return app(StartClassBatchAction::class)->execute($by ?? $this->admin, $class ?? $this->class, $this->term);
    }

    /** One run of the job, in this process (the faked queue would only record a dispatchSync). */
    private function chunk(ReportCardBatch $batch, int $budget = 25): void
    {
        app(Dispatcher::class)->dispatchNow(new GenerateClassReportCardsJob($batch->id, $budget));
    }

    /** Runs job chunks until the batch is no longer queued or running. Returns the number of chunks. */
    private function drain(ReportCardBatch $batch, int $budget = 25): int
    {
        $chunks = 0;
        while ($batch->fresh()->isActive() && $chunks < 200) {
            $this->chunk($batch, $budget);
            $chunks++;
        }

        return $chunks;
    }

    /** @return list<string> */
    private function zipNames(ReportCardBatch $batch): array
    {
        $zip = new \ZipArchive;
        $zip->open(Storage::disk('private')->path((string) $batch->fresh()->zip_path));
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }
        $zip->close();
        sort($names);

        return $names;
    }

    private function mix(Student $student): void
    {
        $this->score($student, $this->makeSubject('Physics'), 'cl1', 70);
        $this->score($student, $this->makeSubject('Physics'), 'midterm', 60, null, 'A-Level');
    }

    public function test_4c_r14_the_job_stops_after_its_budget_and_requeues_from_the_cursor(): void
    {
        $pupils = $this->pupils(3);
        $batch = $this->start();
        Queue::assertPushed(GenerateClassReportCardsJob::class, 1);

        $this->chunk($batch, 0);
        $this->assertSame($pupils[0]->id, (int) $batch->fresh()->cursor);
        $this->assertSame(1, $batch->fresh()->items()->where('state', 'done')->count());
        Queue::assertPushed(GenerateClassReportCardsJob::class, 2);

        $chunks = $this->drain($batch, 0);

        $this->assertSame(3, $chunks, 'two more cards, then the run that finds nothing left and builds the zip');
        $this->assertSame(['done', 3, 3, 0], [$batch->fresh()->status, $batch->fresh()->total, $batch->fresh()->done, $batch->fresh()->failed]);
        $this->assertSame(3, ReportCard::count());
        $this->assertCount(3, $this->zipNames($batch));
    }

    public function test_4c_r15_a_card_that_fails_is_recorded_with_a_code_and_the_class_continues(): void
    {
        $pupils = $this->pupils(3);
        $this->mix($pupils[1]);
        $batch = $this->start();
        $this->drain($batch);

        $item = $batch->items()->where('student_id', $pupils[1]->id)->firstOrFail();
        $this->assertSame(['failed', 'mixed_versions'], [$item->state, $item->failure_code]);
        $this->assertSame(['done', 2, 1], [$batch->fresh()->status, $batch->fresh()->done, $batch->fresh()->failed]);
        $this->assertSame(0, ReportCard::where('student_id', $pupils[1]->id)->count());
        $this->assertSame(2, $batch->items()->where('state', 'done')->count());
    }

    public function test_4c_r16_retry_touches_only_the_failed_cards(): void
    {
        $pupils = $this->pupils(3);
        $this->mix($pupils[1]);
        $batch = $this->start();
        $this->drain($batch);
        $before = ReportCard::orderBy('id')->get()->map(fn ($c) => [$c->id, $c->version, $c->updated_at->toIso8601String()])->all();
        $this->travel(5)->minutes();

        $this->actingAs($this->admin)->post("/reports/cards/batches/{$batch->uuid}/retry")->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(['queued', 0, 1], [$batch->fresh()->status, (int) $batch->fresh()->cursor, $batch->items()->where('state', 'pending')->count()]);
        // Still broken: the retry fails again for the same pupil only.
        $this->drain($batch);
        $this->assertSame(1, $batch->fresh()->failed);

        NumericScore::where('student_id', $pupils[1]->id)->where('scheme_component_id', $this->componentId('midterm', 'A-Level'))->delete();
        $this->allMarks($pupils[1], $this->makeSubject('Physics'), 75);
        $this->actingAs($this->admin)->post("/reports/cards/batches/{$batch->uuid}/retry")->assertRedirect();
        $this->drain($batch);

        $this->assertSame(['done', 3, 0], [$batch->fresh()->status, $batch->fresh()->done, $batch->fresh()->failed]);
        $after = ReportCard::whereIn('id', array_column($before, 0))->orderBy('id')->get()->map(fn ($c) => [$c->id, $c->version, $c->updated_at->toIso8601String()])->all();
        $this->assertSame($before, $after, 'cards that were done are not touched');
        $this->assertSame(3, ReportCard::count());
        $this->assertSame(2, AuditEvent::where('action', 'report_card.batch_retried')->count());
    }

    public function test_a_retry_with_nothing_to_retry_or_while_the_run_is_going_is_refused(): void
    {
        $this->pupils(1);
        $batch = $this->start();
        $this->actingAs($this->admin)->post("/reports/cards/batches/{$batch->uuid}/retry")->assertSessionHasErrors('batch');
        $this->drain($batch);
        $this->actingAs($this->admin)->post("/reports/cards/batches/{$batch->uuid}/retry")->assertSessionHasErrors('batch');
    }

    public function test_4c_r17_a_rerun_with_unchanged_data_writes_no_new_version_and_a_changed_setting_does(): void
    {
        $this->pupils(2);
        $first = $this->start();
        $this->drain($first);
        $this->assertSame(2, ReportCard::count());

        $second = $this->start();
        $this->drain($second);
        $this->assertSame(2, ReportCard::count());
        $this->assertSame(2, $second->items()->where('unchanged', true)->count());
        $this->assertSame(2, $second->fresh()->done);

        Setting::where('key', 'reports.secondary_head_name')->update(['value' => 'Mr. Changed']);
        $third = $this->start();
        $this->drain($third);
        $this->assertSame(4, ReportCard::count());
        $this->assertSame([2, 2], [ReportCard::where('version', 2)->count(), $third->items()->where('unchanged', false)->count()]);
    }

    public function test_4c_r18_the_zip_holds_only_this_classes_ready_cards_and_drafts_are_marked(): void
    {
        $pupils = $this->pupils(3);
        $pupils[0]->update(['admission_number' => 'ZZ-0001', 'first_name' => 'Zuberi-Q', 'last_name' => "O'Neil Mwangi"]);
        $this->mix($pupils[2]);
        $other = $this->enrolStudent($this->classOf('Year 11'));
        $this->allMarks($other, $this->makeSubject('Physics'), 90);
        $otherBatch = $this->start(null, $this->classOf('Year 11'));
        $this->drain($otherBatch);

        $batch = $this->start();
        $this->drain($batch);

        $names = $this->zipNames($batch);
        $this->assertCount(2, $names);
        $this->assertContains('DRAFT_ZZ0001_ZuberiQONeilMwangi.pdf', $names);
        $this->assertSame([2, 2], [$batch->fresh()->zip_files, $batch->fresh()->zip_drafts]);
        foreach ($names as $name) {
            $this->assertMatchesRegularExpression('/^DRAFT_[A-Za-z0-9]+_[A-Za-z0-9]+\.pdf$/', $name);
            $this->assertStringNotContainsString((string) $other->admission_number, $name);
        }
        $this->assertStringStartsWith('report-cards/zips/', $batch->fresh()->zip_path);
        $this->assertTrue($batch->fresh()->zip_expires_at->between(now()->addDays(6), now()->addDays(7)->addMinute()));
    }

    public function test_a_released_term_makes_final_cards_without_the_draft_prefix(): void
    {
        $this->pupils(1);
        $this->release();
        $batch = $this->start();
        $this->drain($batch);

        $this->assertSame(0, $batch->fresh()->zip_drafts);
        $this->assertDoesNotMatchRegularExpression('/DRAFT/', implode(',', $this->zipNames($batch)));
    }

    public function test_4c_r19_the_zip_is_served_only_through_the_policy_and_only_while_it_lives(): void
    {
        $this->pupils(2);
        $batch = $this->start();
        $this->drain($batch);
        $url = "/reports/cards/batches/{$batch->uuid}/zip";
        $homeroom = $this->makeUser('homeroom_teacher', 'igcse');
        $this->makeHomeroom($homeroom, $this->class);
        $other = $this->makeUser('homeroom_teacher', 'igcse');
        $this->makeHomeroom($other, $this->classOf('Year 11'));

        auth()->logout();
        $this->get($url)->assertRedirect('/login');
        $this->actingAs($other)->get($url)->assertForbidden();
        $this->actingAs($this->makeUser('subject_teacher', 'igcse'))->get($url)->assertForbidden();
        $this->actingAs($this->makeUser('admission_officer'))->get($url)->assertForbidden();
        $this->actingAs($homeroom)->get($url)->assertOk()->assertHeader('Content-Type', 'application/zip')->assertHeader('Cache-Control', 'no-store, private');

        $audit = AuditEvent::where('action', 'report_card.zip_downloaded')->firstOrFail();
        $this->assertSame(['class_id' => $this->class->id, 'level_term_id' => $this->term->id, 'files' => 2], $audit->after_json);

        $this->travel(8)->days();
        $this->actingAs($homeroom)->get($url)->assertStatus(410);
        $this->actingAs($this->admin)->get($url)->assertStatus(410);
    }

    public function test_a_zip_of_another_class_is_forbidden_for_a_teacher_of_this_one(): void
    {
        $this->pupils(1);
        $other = $this->enrolStudent($this->classOf('Year 11'));
        $this->allMarks($other, $this->makeSubject('Physics'), 90);
        $theirs = $this->start(null, $this->classOf('Year 11'));
        $this->drain($theirs);
        $homeroom = $this->makeUser('homeroom_teacher', 'igcse');
        $this->makeHomeroom($homeroom, $this->class);

        $this->actingAs($homeroom)->get("/reports/cards/batches/{$theirs->uuid}/zip")->assertForbidden();
    }

    public function test_the_download_route_is_throttled(): void
    {
        $this->pupils(1);
        $batch = $this->start();
        $this->drain($batch);
        $this->travel(8)->days();
        for ($i = 0; $i < 20; $i++) {
            $this->actingAs($this->admin)->get("/reports/cards/batches/{$batch->uuid}/zip")->assertStatus(410);
        }
        $this->actingAs($this->admin)->get("/reports/cards/batches/{$batch->uuid}/zip")->assertStatus(429);
    }

    public function test_the_generate_route_is_throttled(): void
    {
        $this->pupils(1);
        $body = ['class_id' => $this->class->id, 'term_id' => $this->term->term_id];
        for ($i = 0; $i < 6; $i++) {
            $this->actingAs($this->admin)->post('/reports/cards/batches', $body)->assertRedirect();
        }
        $this->actingAs($this->admin)->post('/reports/cards/batches', $body)->assertStatus(429);
    }

    public function test_access_matrix_for_a_class_run(): void
    {
        $this->pupils(1);
        $body = ['class_id' => $this->class->id, 'term_id' => $this->term->term_id];
        $homeroom = $this->makeUser('homeroom_teacher', 'igcse');
        $this->makeHomeroom($homeroom, $this->class);
        $assistant = $this->makeUser('assistant_teacher', 'igcse');
        $this->makeHomeroom($assistant, $this->class, 'assistant');
        $otherHomeroom = $this->makeUser('homeroom_teacher', 'igcse');
        $this->makeHomeroom($otherHomeroom, $this->classOf('Year 11'));
        $subject = $this->makeUser('subject_teacher', 'igcse');
        $this->assignTeacher($subject, $this->class, $this->makeSubject('Physics'));
        $granted = $this->makeUser('subject_teacher', 'igcse');
        $granted->givePermissionTo('reports.generate');
        $this->assignTeacher($granted, $this->class, $this->makeSubject('Physics'));

        $allowed = [$homeroom, $assistant, $this->makeUser('head_of_secondary', 'igcse'), $this->makeUser('deputy_upper_secondary'), $this->admin, $this->makeUser('super_admin')];
        $refused = [$otherHomeroom, $subject, $granted, $this->makeUser('admission_officer'), $this->makeUser('head_of_primary', 'primary'), $this->makeUser('deputy_lower_secondary')];

        foreach ($refused as $user) {
            $this->actingAs($user)->post('/reports/cards/batches', $body)->assertForbidden();
        }
        $this->assertSame(0, ReportCardBatch::count());
        foreach ($allowed as $user) {
            ReportCardBatch::query()->delete();
            $this->actingAs($user)->post('/reports/cards/batches', $body)->assertRedirect()->assertSessionHasNoErrors();
            $this->assertSame(1, ReportCardBatch::count(), 'a batch for '.$user->roles->pluck('name')->first());
        }
    }

    public function test_a_whole_section_is_for_heads_deputies_in_band_and_admins_only(): void
    {
        $this->pupils(1);
        $body = ['class_id' => $this->class->id, 'term_id' => $this->term->term_id, 'scope' => 'section'];
        $homeroom = $this->makeUser('homeroom_teacher', 'igcse');
        $this->makeHomeroom($homeroom, $this->class);
        foreach ([$homeroom, $this->makeUser('head_of_primary', 'primary'), $this->makeUser('deputy_lower_secondary'), $this->makeUser('subject_teacher', 'igcse'), $this->makeUser('admission_officer')] as $user) {
            $this->actingAs($user)->post('/reports/cards/batches', $body)->assertForbidden();
        }
        $this->assertSame(0, ReportCardBatch::count());

        $classes = SchoolClass::whereIn('year_group_id', Section::where('code', 'igcse')->firstOrFail()->yearGroups()->select('id'))->count();
        $this->actingAs($this->makeUser('head_of_secondary', 'igcse'))->post('/reports/cards/batches', $body)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($classes, ReportCardBatch::count());
        $this->assertSame(['section'], ReportCardBatch::pluck('scope')->unique()->all());

        ReportCardBatch::query()->delete();
        $this->actingAs($this->makeUser('deputy_upper_secondary'))->post('/reports/cards/batches', $body)->assertRedirect();
        $this->assertSame($classes, ReportCardBatch::count());
    }

    public function test_a_homeroom_teacher_of_every_class_of_the_section_still_cannot_run_the_whole_section(): void
    {
        $this->pupils(1);
        $homeroom = $this->makeUser('homeroom_teacher', 'igcse');
        foreach (SchoolClass::whereIn('year_group_id', Section::where('code', 'igcse')->firstOrFail()->yearGroups()->select('id'))->get() as $i => $class) {
            $this->makeHomeroom($homeroom, $class, $i === 0 ? 'homeroom' : 'assistant');
        }

        $this->actingAs($homeroom)->post('/reports/cards/batches', ['class_id' => $this->class->id, 'term_id' => $this->term->term_id, 'scope' => 'section'])->assertForbidden();
        $this->assertSame(0, ReportCardBatch::count());
    }

    public function test_a_card_that_could_not_be_drawn_is_not_in_the_zip(): void
    {
        $this->pupils(2);
        app(StoreReportAssetAction::class)->execute($this->admin, 'logo', UploadedFile::fake()->createWithContent('a.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==')));
        CardPdf::$gdLoaded = false;
        $batch = $this->start();
        $this->drain($batch);
        CardPdf::$gdLoaded = null;

        $this->assertSame(['done', 0, 2, 0], [$batch->fresh()->status, $batch->fresh()->done, $batch->fresh()->failed, $batch->fresh()->zip_files]);
        $this->assertNull($batch->fresh()->zip_path);
        $this->assertSame(['gd_missing'], $batch->items()->pluck('failure_code')->unique()->all());
    }

    public function test_a_leader_of_another_section_with_one_class_here_cannot_run_the_whole_section(): void
    {
        $this->pupils(1);
        $head = $this->makeUser('head_of_primary', 'primary');
        $this->makeHomeroom($head, $this->class);
        $body = ['class_id' => $this->class->id, 'term_id' => $this->term->term_id];

        $this->actingAs($head)->post('/reports/cards/batches', $body + ['scope' => 'section'])->assertForbidden();
        $this->assertSame(0, ReportCardBatch::count());
        $this->actingAs($head)->post('/reports/cards/batches', $body)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, ReportCardBatch::count());
    }

    public function test_the_zip_builder_trusts_neither_the_item_state_nor_the_card_state_alone(): void
    {
        [$ok, $failedItem, $notReady] = $this->pupils(3);
        $disk = Storage::disk('private');
        $disk->put('report-cards/a.pdf', 'pdf');
        $batch = ReportCardBatch::factory()->create(['class_id' => $this->class->id, 'section_id' => $this->class->yearGroup->section_id, 'level_term_id' => $this->term->id, 'status' => 'done']);
        $card = fn (Student $s, string $state) => ReportCard::factory()->create(['template_id' => ReportTemplate::where('key', 'secondary')->value('id'), 'student_id' => $s->id, 'level_term_id' => $this->term->id, 'render_state' => $state, 'pdf_path' => 'report-cards/a.pdf']);
        $batch->items()->create(['student_id' => $ok->id, 'state' => 'done', 'report_card_id' => $card($ok, 'ready')->id]);
        // A failed item whose card is ready (an older version drew fine) and a done item whose card is not ready: neither goes in the zip.
        $batch->items()->create(['student_id' => $failedItem->id, 'state' => 'failed', 'failure_code' => 'render_failed', 'report_card_id' => $card($failedItem, 'ready')->id]);
        $batch->items()->create(['student_id' => $notReady->id, 'state' => 'done', 'report_card_id' => $card($notReady, 'failed')->id]);

        app(BuildBatchZipAction::class)->execute($batch);

        $this->assertSame(1, $batch->fresh()->zip_files);
        $this->assertCount(1, $this->zipNames($batch));
    }

    public function test_the_class_page_gives_each_pupil_a_state_and_the_run_and_hides_the_term_reason_from_teachers(): void
    {
        $pupils = $this->pupils(2);
        $this->mix($pupils[1]);
        ReportCardTerm::query()->update(['reason' => 'Results checked by the head']);
        $batch = $this->start();
        $this->drain($batch);
        $url = "/reports/cards?class_id={$this->class->id}&term_id={$this->term->term_id}";
        $homeroom = $this->makeUser('homeroom_teacher', 'igcse');
        $this->makeHomeroom($homeroom, $this->class);

        $this->actingAs($this->admin)->get($url)->assertOk()->assertInertia(fn ($p) => $p->loadDeferredProps(fn ($p) => $p
            ->where('run.counts', ['none' => 0, 'generating' => 0, 'ready' => 0, 'draft' => 1, 'failed' => 1, 'total' => 2])
            ->where('run.batch.status', 'done')->where('run.batch.zip_drafts', 1)->where('run.batch.zip_ready', true)
            ->where('run.term_open', true)->where('run.can_manage_term', true)->where('run.can_section', true)->where('run.term_reason', 'Results checked by the head')
            ->where('run.pupils.1.problem', fn ($m) => str_contains($m, 'different versions of the grading scheme') && ! str_contains($m, 'mixed_versions'))));
        $json = '';
        $this->actingAs($homeroom)->get($url)->assertOk()->assertInertia(function ($p) use (&$json) {
            $p->loadDeferredProps(function ($p) use (&$json) {
                $p->where('run.can_generate', true)->where('run.can_manage_term', false)->where('run.can_section', false)->where('run.term_reason', null);
                $json = json_encode($p->toArray());
            });
        });
        $this->assertStringNotContainsString('Results checked', $json);

        ReportCardTerm::query()->update(['mode' => 'closed']);
        $this->actingAs($homeroom)->get($url)->assertInertia(fn ($p) => $p->loadDeferredProps(fn ($p) => $p->where('run.term_open', false)));
    }

    public function test_a_zip_step_that_fails_stops_the_run_with_a_code_and_a_retry_builds_it_again(): void
    {
        $this->pupils(2);
        $this->app->bind(BuildBatchZipAction::class, fn () => new class extends BuildBatchZipAction
        {
            public function execute(ReportCardBatch $batch): void
            {
                throw new \RuntimeException('disk full for Zuberi');
            }
        });
        $batch = $this->start();
        $this->drain($batch);

        $this->assertSame(['failed', 'zip_failed', 2], [$batch->fresh()->status, $batch->fresh()->failure_code, $batch->items()->where('state', 'done')->count()]);
        $this->assertStringNotContainsString('Zuberi', json_encode(AuditEvent::all()->toArray()));

        $this->app->forgetInstance(BuildBatchZipAction::class);
        $this->app->offsetUnset(BuildBatchZipAction::class);
        $this->actingAs($this->admin)->post("/reports/cards/batches/{$batch->uuid}/retry")->assertSessionHasNoErrors();
        $this->drain($batch);
        $this->assertSame(['done', 2], [$batch->fresh()->status, $batch->fresh()->zip_files]);
    }

    public function test_a_retry_makes_the_person_who_retried_the_owner_of_the_run_and_refuses_when_another_run_is_going(): void
    {
        $this->pupils(1);
        $this->mix($this->enrolStudent($this->class));
        $batch = $this->start();
        $this->drain($batch);
        $head = $this->makeUser('head_of_secondary', 'igcse');

        $other = ReportCardBatch::factory()->create(['class_id' => $this->class->id, 'section_id' => $batch->section_id, 'level_term_id' => $this->term->id, 'status' => 'queued']);
        $this->actingAs($head)->post("/reports/cards/batches/{$batch->uuid}/retry")->assertSessionHasErrors('batch');
        $other->delete();

        $this->actingAs($head)->post("/reports/cards/batches/{$batch->uuid}/retry")->assertSessionHasNoErrors();
        $this->assertSame($head->id, $batch->fresh()->requested_by);
        $this->admin->update(['is_active' => false]);
        $this->drain($batch);
        $this->assertNotSame('access_lost', $batch->fresh()->failure_code);
    }

    public function test_a_stale_run_is_started_again_by_the_next_generate_click(): void
    {
        $this->pupils(1);
        $first = $this->start();
        $this->travel(11)->minutes();
        $second = $this->start();

        $this->assertSame($first->id, $second->id);
        Queue::assertPushed(GenerateClassReportCardsJob::class, 2);
    }

    public function test_a_second_worker_on_the_same_batch_does_nothing_while_the_first_holds_the_lock(): void
    {
        $this->pupils(2);
        $batch = $this->start();
        $lock = Cache::lock('report-card-batch:'.$batch->id, 60);
        $this->assertTrue($lock->get());

        $this->chunk($batch);
        (new GenerateClassReportCardsJob($batch->id))->failed(new \RuntimeException('second delivery'));
        $this->assertSame(['queued', 0], [$batch->fresh()->status, ReportCard::count()]);

        $lock->release();
        $this->drain($batch);
        $this->assertSame(['done', 2], [$batch->fresh()->status, ReportCard::count()]);
    }

    public function test_a_card_being_drawn_elsewhere_is_marked_so_not_as_a_render_failure(): void
    {
        [$pupil] = $this->pupils(1);
        app(GenerateReportCardAction::class)->execute($this->admin, $pupil, $this->term);
        ReportCard::query()->update(['render_state' => 'rendering', 'updated_at' => now()]);
        $batch = $this->start();
        $this->drain($batch);

        $this->assertSame(['failed', 'being_made'], [$batch->items()->first()->state, $batch->items()->first()->failure_code]);
    }

    public function test_an_unexpected_error_on_one_card_logs_ids_and_the_class_only(): void
    {
        $this->pupils(2);
        Log::spy();
        $this->app->bind(GenerateReportCardAction::class, fn () => new class(app(CardDataBuilder::class)) extends GenerateReportCardAction
        {
            public function prepare(User $actor, Student $student, LevelTerm $levelTerm): ReportCard
            {
                throw new \RuntimeException('SQL with Zuberi Mwangi comment text');
            }
        });
        $batch = $this->start();
        $this->drain($batch);

        $this->assertSame(['done', 0, 2], [$batch->fresh()->status, $batch->fresh()->done, $batch->fresh()->failed]);
        $this->assertSame(['render_failed'], $batch->items()->pluck('failure_code')->unique()->all());
        Log::shouldHaveReceived('warning')->withArgs(fn ($m, $c) => $m === 'report_card.item_failed' && ! str_contains(json_encode($c), 'Zuberi') && $c['exception'] === \RuntimeException::class)->twice();
    }

    public function test_a_failed_card_reads_ready_again_once_the_pupil_has_a_newer_ready_card(): void
    {
        $pupils = $this->pupils(2);
        $this->mix($pupils[1]);
        $batch = $this->start();
        $this->drain($batch);
        $url = "/reports/cards?class_id={$this->class->id}&term_id={$this->term->term_id}";
        $this->actingAs($this->admin)->get($url)->assertInertia(fn ($p) => $p->loadDeferredProps(fn ($p) => $p->where('run.counts.failed', 1)));

        // The head corrects the marks and makes the card on the single-card page.
        NumericScore::where('student_id', $pupils[1]->id)->where('scheme_component_id', $this->componentId('midterm', 'A-Level'))->delete();
        $this->allMarks($pupils[1], $this->makeSubject('Physics'), 75);
        $this->travel(1)->minutes();
        $card = app(GenerateReportCardAction::class)->prepare($this->admin, $pupils[1], $this->term);
        (new RenderReportCardJob($card->id))->handle(app(CardPdf::class));

        $this->actingAs($this->admin)->get($url)->assertInertia(fn ($p) => $p->loadDeferredProps(fn ($p) => $p->where('run.counts.failed', 0)->where('run.counts.draft', 2)));
    }

    public function test_the_single_card_page_refuses_a_closed_term_with_the_plain_message(): void
    {
        [$pupil] = $this->pupils(1);
        ReportCardTerm::query()->update(['mode' => 'closed']);

        $this->actingAs($this->admin)->post('/reports/cards', ['student_id' => $pupil->id, 'term_id' => $this->term->term_id])
            ->assertSessionHasErrors(['card' => 'Cards are not open for this term. An administrator opens a term for cards.']);
        $this->assertSame(0, ReportCard::count());
    }

    public function test_a_whole_section_run_skips_retired_classes_and_counts_only_new_runs(): void
    {
        $this->pupils(1);
        $classes = SchoolClass::whereIn('year_group_id', Section::where('code', 'igcse')->firstOrFail()->yearGroups()->select('id'))->get();
        $classes->last()->update(['is_active' => false]);
        $head = $this->makeUser('head_of_secondary', 'igcse');
        $body = ['class_id' => $this->class->id, 'term_id' => $this->term->term_id, 'scope' => 'section'];

        $this->actingAs($head)->post('/reports/cards/batches', $body)->assertSessionHas('message', 'Card runs queued for '.($classes->count() - 1).' classes.');
        $this->assertFalse(ReportCardBatch::where('class_id', $classes->last()->id)->exists());
        $this->actingAs($head)->post('/reports/cards/batches', $body)->assertSessionHas('message', 'Every class of the section already has a run going.');
    }

    public function test_two_clicks_on_generate_make_one_batch(): void
    {
        $this->pupils(2);
        $first = $this->start();
        $second = $this->start($this->makeUser('head_of_secondary', 'igcse'));

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, ReportCardBatch::count());
        $this->assertSame(2, $first->items()->count());
        Queue::assertPushed(GenerateClassReportCardsJob::class, 1);
        $this->assertSame(1, AuditEvent::where('action', 'report_card.batch_queued')->count());
    }

    public function test_a_withdrawn_pupil_is_left_out_and_a_pupil_with_no_marks_is_a_draft_not_a_failure(): void
    {
        $this->pupils(1);
        $blank = $this->enrolStudent($this->class);
        $left = $this->enrolStudent($this->class, 'left');
        $transferred = $this->enrolStudent($this->class, 'transferred');
        $batch = $this->start();
        $this->drain($batch);

        $this->assertSame(2, $batch->fresh()->total);
        $this->assertSame(0, $batch->items()->whereIn('student_id', [$left->id, $transferred->id])->count());
        $item = $batch->items()->where('student_id', $blank->id)->firstOrFail();
        $this->assertSame('done', $item->state);
        $this->assertTrue($item->card->provisional);
        $this->assertSame(2, $batch->fresh()->zip_files);
    }

    public function test_a_worker_killed_mid_run_is_picked_up_by_a_retry_after_ten_minutes(): void
    {
        $this->pupils(3);
        $batch = $this->start();
        $this->chunk($batch, 0);
        $this->assertSame('running', $batch->fresh()->status);
        $done = $batch->items()->where('state', 'done')->pluck('id')->all();

        $this->actingAs($this->admin)->post("/reports/cards/batches/{$batch->uuid}/retry")->assertSessionHasErrors('batch');
        $this->travel(11)->minutes();
        $this->actingAs($this->admin)->post("/reports/cards/batches/{$batch->uuid}/retry")->assertSessionHasNoErrors();
        $this->drain($batch);

        $this->assertSame(['done', 3], [$batch->fresh()->status, $batch->fresh()->done]);
        $this->assertSame(3, ReportCard::count());
        $this->assertSame($done, $batch->items()->whereIn('id', $done)->pluck('id')->all());
    }

    public function test_the_term_closing_or_the_requester_losing_access_stops_the_run(): void
    {
        $this->pupils(2);
        $batch = $this->start();
        ReportCardTerm::query()->update(['mode' => 'closed']);
        $this->drain($batch);
        $this->assertSame(['failed', 'term_not_open', 0], [$batch->fresh()->status, $batch->fresh()->failure_code, ReportCard::count()]);

        $this->openCards();
        $head = $this->makeUser('homeroom_teacher', 'igcse');
        $this->makeHomeroom($head, $this->class);
        $second = $this->start($head);
        $head->removeRole('homeroom_teacher');
        $this->drain($second);
        $this->assertSame(['failed', 'access_lost', 0], [$second->fresh()->status, $second->fresh()->failure_code, ReportCard::count()]);
        $this->assertSame(2, AuditEvent::where('action', 'report_card.batch_failed')->count());
    }

    public function test_a_job_that_dies_marks_the_batch_failed_without_the_error_text(): void
    {
        $this->pupils(1);
        $batch = $this->start();
        (new GenerateClassReportCardsJob($batch->id))->failed(new \RuntimeException('Zuberi Mwangi 87%'));

        $this->assertSame(['failed', 'job_failed'], [$batch->fresh()->status, $batch->fresh()->failure_code]);
        $this->assertStringNotContainsString('Zuberi', json_encode(AuditEvent::all()->toArray()));
    }

    public function test_the_audit_keeps_ids_and_counts_never_names_marks_or_comments(): void
    {
        [$pupil] = $this->pupils(1);
        $pupil->update(['first_name' => 'Zuberi', 'last_name' => 'Quentin']);
        ReportComment::create(['student_id' => $pupil->id, 'level_term_id' => $this->term->id, 'class_teacher_notes' => 'Secretcomment about Zuberi']);
        $batch = $this->start();
        $this->drain($batch);
        $this->actingAs($this->admin)->get("/reports/cards/batches/{$batch->uuid}/zip")->assertOk();
        $this->actingAs($this->admin)->get('/reports/cards/'.ReportCard::firstOrFail()->id.'/pdf')->assertOk();

        $log = json_encode(AuditEvent::all()->toArray());
        foreach (['Zuberi', 'Quentin', 'Secretcomment', $pupil->admission_number] as $needle) {
            $this->assertStringNotContainsString((string) $needle, $log);
        }
        $this->assertSame(['report_card.batch_queued', 'report_card.generated', 'report_card.batch_finished', 'report_card.zip_downloaded', 'report_card.pdf_downloaded'], AuditEvent::where('action', 'like', 'report_card.%')->orderBy('id')->pluck('action')->unique()->values()->all());
    }

    public function test_markup_in_a_comment_is_escaped_through_the_batch_path(): void
    {
        [$pupil] = $this->pupils(1);
        ReportComment::create(['student_id' => $pupil->id, 'level_term_id' => $this->term->id, 'class_teacher_notes' => '<script>alert(1)</script> & more']);
        $batch = $this->start();
        $this->drain($batch);

        $card = ReportCard::with('template')->firstOrFail();
        $html = view($card->template->view, ['d' => $card->payload, 'img' => [], 'printedOn' => 'x', 'px' => 10])->render();
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt; &amp; more', $html);
    }

    public function test_the_purge_deletes_expired_zips_keeps_live_ones_and_is_scheduled(): void
    {
        $this->pupils(1);
        $old = $this->start();
        $this->drain($old);
        $oldPath = $old->fresh()->zip_path;
        $this->travel(8)->days();
        $this->openCards();
        $live = $this->start(null, $this->class);
        $this->drain($live);
        $livePath = $live->fresh()->zip_path;

        $this->artisan('report-cards:purge-zips')->assertSuccessful();

        Storage::disk('private')->assertMissing($oldPath);
        Storage::disk('private')->assertExists($livePath);
        $this->assertNull($old->fresh()->zip_path);
        $this->assertSame($livePath, $live->fresh()->zip_path);
        $this->assertSame(1, AuditEvent::where('action', 'report_card.zips_purged')->count());
        $this->artisan('schedule:list')->expectsOutputToContain('report-cards:purge-zips')->assertSuccessful();
    }
}
