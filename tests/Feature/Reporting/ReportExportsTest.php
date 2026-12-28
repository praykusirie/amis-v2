<?php

namespace Tests\Feature\Reporting;

use App\Models\User;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Reporting\Actions\CreateReportExportAction;
use App\Modules\Reporting\Jobs\CleanupExpiredReportExportsJob;
use App\Modules\Reporting\Jobs\GenerateReportExportJob;
use App\Modules\Reporting\Models\ReportExport;
use App\Modules\Reporting\Support\Column;
use App\Modules\Reporting\Support\ComputedSource;
use App\Modules\Reporting\Support\ExportWriter;
use App\Modules\Reporting\Support\ReportRegistry;
use App\Modules\Reporting\Support\Sanitizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use OpenSpout\Reader\XLSX\Reader;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\ReportsWorld;
use Tests\TestCase;

class ReportExportsTest extends TestCase
{
    use RefreshDatabase;
    use ReportsWorld;

    private const URL = '/reports/students/student-list/exports';

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        Storage::fake('private');
    }

    private function exportRow(User $user, string $format = 'csv', string $status = 'ready', array $spec = []): ReportExport
    {
        return ReportExport::create([
            'uuid' => (string) Str::uuid(), 'user_id' => $user->id, 'report_key' => 'student-list', 'format' => $format,
            'status' => $status, 'spec' => $spec, 'row_count' => 0, 'expires_at' => now()->addDays(7),
        ]);
    }

    public function test_export_needs_the_files_download_permission_on_route_and_job(): void
    {
        $this->enrolStudent($this->classOf('Year 10'));
        $head = $this->makeUser('head_of_secondary', 'igcse');
        $this->assertFalse($head->can('files.download'));
        $this->actingAs($head)->post(self::URL, ['format' => 'csv'])->assertForbidden();

        $granted = $this->makeUser('head_of_secondary', 'igcse');
        $granted->givePermissionTo('files.download');
        $this->actingAs($granted)->post(self::URL, ['format' => 'csv'])->assertOk();

        // The right is checked again when the job runs.
        $export = $this->exportRow($head, 'csv', 'queued');
        (new GenerateReportExportJob($export->id))->handle(app(ReportRegistry::class));
        $this->assertSame(['failed', 'forbidden'], [$export->fresh()->status, $export->fresh()->failure_code]);
    }

    public function test_a_streamed_csv_and_xlsx_match_the_view_and_the_xlsx_carries_the_filters_sheet(): void
    {
        $class = $this->classOf('Year 10');
        $a = $this->enrolStudent($class);
        $a->update(['last_name' => 'Zed', 'first_name' => 'Amy', 'gender' => 'F']);
        $this->enrolStudent($this->classOf('Year 8'))->update(['last_name' => 'Other']);
        $admin = $this->makeUser('admin');
        $query = ['class_id' => $class->id, 'year' => $this->year->id];

        $csv = $this->actingAs($admin)->post(self::URL, ['format' => 'csv'] + $query);
        $csv->assertOk()->assertHeader('Cache-Control');
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv->streamedContent());
        file_put_contents($csvPath = Storage::disk('private')->path('t.csv'), $csv->streamedContent());
        $rows = $this->readRows($csvPath, 'csv');
        $this->assertSame(['Admission no', 'Student', 'Class', 'Section', 'Gender', 'Status'], array_map(fn ($v) => ltrim((string) $v, "\xEF\xBB\xBF"), $rows[0]));
        $this->assertCount(2, $rows);
        $this->assertSame('Zed, Amy', $rows[1][1]);

        $xlsx = $this->actingAs($admin)->post(self::URL, ['format' => 'xlsx'] + $query);
        file_put_contents($xPath = Storage::disk('private')->path('t.xlsx'), $xlsx->streamedContent());
        $this->assertSame('Zed, Amy', $this->readRows($xPath, 'xlsx')[1][1]);
        $reader = new Reader;
        $reader->open($xPath);
        $names = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            $names[] = $sheet->getName();
        }
        $this->assertSame(['Report', 'Filters'], $names);
    }

    public function test_cells_that_start_like_formulas_are_neutralised_but_numbers_stay_numbers(): void
    {
        $this->assertSame("'=HYPERLINK(\"x\")", Sanitizer::cell('=HYPERLINK("x")'));
        foreach (['+1', '-1', '@a', "\tx", "\rx"] as $bad) {
            $this->assertSame("'".$bad, Sanitizer::cell($bad));
        }
        $this->assertSame(-5, Sanitizer::cell(-5));
        $this->assertSame(55.5, Sanitizer::cell(55.5));

        $class = $this->classOf('Year 10');
        $this->enrolStudent($class)->update(['first_name' => 'Evil', 'last_name' => '=SUM(A1)']);
        $res = $this->actingAs($this->makeUser('admin'))->post(self::URL, ['format' => 'csv', 'class_id' => $class->id, 'year' => $this->year->id]);
        $this->assertStringContainsString("'=SUM(A1), Evil", $res->streamedContent());
    }

    public function test_threshold_up_to_1000_streams_above_queues_and_pdf_always_queues(): void
    {
        Bus::fake([GenerateReportExportJob::class]);
        $class = $this->classOf('Year 10');
        $this->bulkEnrol($class, 1000);
        $admin = $this->makeUser('admin');
        $q = ['class_id' => $class->id, 'year' => $this->year->id];

        $this->actingAs($admin)->post(self::URL, ['format' => 'csv'] + $q)->assertOk()->assertDownload();
        Bus::assertNothingDispatched();

        $this->enrolStudent($class); // 1,001
        $this->actingAs($admin)->post(self::URL, ['format' => 'csv'] + $q)->assertRedirect(route('reports.exports.index'));
        Bus::assertDispatchedTimes(GenerateReportExportJob::class, 1);

        $small = $this->classOf('Year 8');
        $this->enrolStudent($small);
        $this->actingAs($admin)->post(self::URL, ['format' => 'pdf', 'class_id' => $small->id, 'year' => $this->year->id])->assertRedirect(route('reports.exports.index'));
        Bus::assertDispatchedTimes(GenerateReportExportJob::class, 2);
        $this->assertSame(2, ReportExport::count());
    }

    public function test_pdf_is_refused_above_500_rows_or_12_columns(): void
    {
        Bus::fake();
        $class = $this->classOf('Year 10');
        $this->bulkEnrol($class, 501);
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->post(self::URL, ['format' => 'pdf', 'class_id' => $class->id, 'year' => $this->year->id])->assertSessionHasErrors('format');
        $this->assertSame(0, ReportExport::count());
        $this->assertSame([1000, 500, 12], [CreateReportExportAction::STREAM_LIMIT, CreateReportExportAction::PDF_MAX_ROWS, CreateReportExportAction::PDF_MAX_COLUMNS]);
    }

    public function test_the_job_writes_to_private_storage_sets_expiry_and_a_rerun_overwrites_the_same_file(): void
    {
        $class = $this->classOf('Year 10');
        $this->enrolStudent($class);
        $admin = $this->makeUser('admin');
        $spec = ['filters' => ['class_id' => (string) $class->id, 'year' => (string) $this->year->id], 'columns' => []];
        $this->actingAs($admin)->post(self::URL, ['format' => 'pdf', 'class_id' => $class->id, 'year' => $this->year->id]);
        $export = ReportExport::firstOrFail();

        $this->assertSame('ready', $export->fresh()->status, 'sync queue runs the job');
        $path = $export->fresh()->file_path;
        $this->assertSame("report-exports/{$export->uuid}.pdf", $path);
        Storage::disk('private')->assertExists($path);
        $this->assertStringStartsWith('%PDF', Storage::disk('private')->get($path));
        $this->assertEqualsWithDelta(now()->addDays(7)->timestamp, $export->fresh()->expires_at->timestamp, 5);

        (new GenerateReportExportJob($export->id))->handle(app(ReportRegistry::class));
        $this->assertCount(1, Storage::disk('private')->files('report-exports'));
        $this->assertNotNull($spec);
    }

    public function test_real_disk_the_job_writes_to_the_configured_private_disk(): void
    {
        $root = sys_get_temp_dir().'/amis-report-real-'.uniqid();
        config(['filesystems.disks.private.root' => $root]);
        Storage::forgetDisk('private'); // the real disk definition from config, not the fake set up earlier

        try {
            $class = $this->classOf('Year 10');
            $this->enrolStudent($class);
            $export = $this->exportRow($this->makeUser('admin'), 'csv', 'queued', ['filters' => ['class_id' => (string) $class->id, 'year' => (string) $this->year->id]]);
            (new GenerateReportExportJob($export->id))->handle(app(ReportRegistry::class));

            $this->assertSame('ready', $export->fresh()->status);
            $this->assertFileExists($root.'/'.$export->fresh()->file_path);
            $this->assertFileDoesNotExist(storage_path('app/public/'.$export->fresh()->file_path));
        } finally {
            Storage::forgetDisk('private');
            File::deleteDirectory($root);
        }
    }

    public function test_a_failed_job_stores_a_code_and_never_the_exception_message(): void
    {
        $admin = $this->makeUser('admin');
        $export = $this->exportRow($admin, 'csv', 'queued', ['filters' => ['class_id' => '999999'], 'columns' => ['nope']]);
        $export->update(['report_key' => 'does-not-exist']);
        (new GenerateReportExportJob($export->id))->handle(app(ReportRegistry::class));

        $fresh = $export->fresh();
        $this->assertSame('failed', $fresh->status);
        $this->assertContains($fresh->failure_code, ['forbidden', 'error']);
        $this->assertStringNotContainsString('does-not-exist', (string) $fresh->failure_code);
    }

    public function test_my_exports_lists_only_my_files_with_signed_links_that_expire_or_break_when_tampered(): void
    {
        $me = $this->makeUser('admin');
        $other = $this->makeUser('admin');
        $mine = $this->exportRow($me);
        $mine->update(['file_path' => 'report-exports/m.csv']);
        Storage::disk('private')->put('report-exports/m.csv', "a,b\n");
        $this->exportRow($other);

        $props = $this->props($this->actingAs($me)->get('/reports/exports'));
        $this->assertSame([$mine->uuid], array_column($props['exports'], 'id'));
        $url = $props['exports'][0]['download_url'];
        $this->assertNotNull($url);

        $this->actingAs($me)->get($url)->assertOk();
        $this->actingAs($me)->get(route('reports.exports.download', $mine->uuid))->assertForbidden();
        $this->actingAs($me)->get($url.'x')->assertForbidden();
        $this->actingAs($other)->get($url)->assertForbidden();

        $this->travel(11)->minutes();
        $this->actingAs($me)->get($url)->assertForbidden();
    }

    public function test_expired_exports_give_410_and_revoked_permission_blocks_downloads_and_deletes(): void
    {
        $me = $this->makeUser('head_of_secondary', 'igcse');
        $me->givePermissionTo('files.download');
        $e = $this->exportRow($me);
        $e->update(['file_path' => 'report-exports/e.csv']);
        Storage::disk('private')->put('report-exports/e.csv', 'x');
        $signed = fn () => URL::temporarySignedRoute('reports.exports.download', now()->addMinutes(10), ['export' => $e->uuid]);

        $this->actingAs($me)->get($signed())->assertOk();
        $e->update(['expires_at' => now()->subMinute()]);
        $this->actingAs($me)->get($signed())->assertStatus(410);

        $e->update(['expires_at' => now()->addDay()]);
        $me->revokePermissionTo('files.download');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($me->fresh())->get($signed())->assertForbidden();
        $this->actingAs($me->fresh())->delete(route('reports.exports.destroy', $e->uuid))->assertForbidden();
    }

    public function test_audit_holds_ids_and_keys_but_no_row_data_and_text_search_is_logged_as_set(): void
    {
        $class = $this->classOf('Year 10');
        $this->enrolStudent($class)->update(['last_name' => 'Secretname']);
        $admin = $this->makeUser('admin');
        $this->actingAs($admin)->post(self::URL, ['format' => 'csv', 'class_id' => $class->id, 'year' => $this->year->id, 'search' => 'Secretname'])->assertOk()->streamedContent();

        $log = AuditEvent::where('action', 'report.exported')->latest('id')->firstOrFail();
        $json = json_encode($log->getAttributes());
        $this->assertStringNotContainsString('Secretname', $json);
        $this->assertStringContainsString('set', $json);
        $this->assertStringContainsString('student-list', $json);
    }

    public function test_the_cleanup_job_deletes_files_and_marks_old_exports_expired(): void
    {
        $admin = $this->makeUser('admin');
        $old = $this->exportRow($admin);
        $old->update(['file_path' => 'report-exports/old.csv', 'expires_at' => now()->subDay()]);
        Storage::disk('private')->put('report-exports/old.csv', 'x');
        $fresh = $this->exportRow($admin);
        $fresh->update(['file_path' => 'report-exports/new.csv']);
        Storage::disk('private')->put('report-exports/new.csv', 'x');

        $stuck = $this->exportRow($admin, 'csv', 'running');
        $stuck->update(['started_at' => now()->subMinutes(20)]);

        (new CleanupExpiredReportExportsJob)->handle();

        $this->assertSame(['failed', 'error'], [$stuck->fresh()->status, $stuck->fresh()->failure_code]);

        Storage::disk('private')->assertMissing('report-exports/old.csv');
        Storage::disk('private')->assertExists('report-exports/new.csv');
        $this->assertSame('expired', $old->fresh()->status);
        $this->assertSame('ready', $fresh->fresh()->status);
    }

    public function test_export_creation_is_throttled_to_ten_a_minute(): void
    {
        $admin = $this->makeUser('admin');
        for ($i = 0; $i < 10; $i++) {
            $this->actingAs($admin)->post(self::URL, ['format' => 'csv'])->assertOk()->streamedContent();
        }
        $this->actingAs($admin)->post(self::URL, ['format' => 'csv'])->assertStatus(429);
    }

    public function test_pdf_escapes_markup_in_cells(): void
    {
        $class = $this->classOf('Year 10');
        $this->enrolStudent($class)->update(['first_name' => '<script>alert(1)</script>', 'last_name' => 'X']);
        $admin = $this->makeUser('admin');
        $this->actingAs($admin)->post(self::URL, ['format' => 'pdf', 'class_id' => $class->id, 'year' => $this->year->id]);

        $export = ReportExport::firstOrFail()->fresh();
        $this->assertSame('ready', $export->status);
        $this->assertStringStartsWith('%PDF', Storage::disk('private')->get($export->file_path));

        $source = new ComputedSource([['student' => '<script>alert(1)</script>']], 'student', 'asc');
        [$html] = ExportWriter::pdfHtml([new Column('student', 'Student <b>')], $source, [['Search', '<img src=x>']], '<i>T</i>');
        $this->assertStringContainsString('&lt;script&gt;', $html);
        foreach (['<script>', '<img', '<b>', '<i>'] as $raw) {
            $this->assertStringNotContainsString($raw, $html);
        }
    }

    public function test_reports_has_no_write_route_but_creating_and_deleting_an_export(): void
    {
        $writes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($r) => str_starts_with((string) $r->getName(), 'reports.') && array_diff($r->methods(), ['GET', 'HEAD']) !== [])
            ->map(fn ($r) => $r->getName())->values()->all();

        // The data reports stay read-only. The branding writes (4b1) are the only other writes under reports.*; each is covered by ReportBrandingTest.
        $this->assertEqualsCanonicalizing([
            'reports.exports.store', 'reports.exports.destroy',
            'reports.branding.settings', 'reports.branding.assets.store', 'reports.branding.assets.destroy',
            'reports.cards.store',
            // 4c: class runs, retry and the term switch; each is covered by ReportCardBatchesTest or ReportCardTermTest.
            'reports.cards.batches.store', 'reports.cards.batches.retry', 'reports.cards.terms.update',
            // 4d: approve, publish, unpublish, withdraw; each is covered by ReportCardApprovalTest.
            'reports.cards.approve', 'reports.cards.publish', 'reports.cards.unpublish', 'reports.cards.withdraw',
        ], $writes);
    }
}
