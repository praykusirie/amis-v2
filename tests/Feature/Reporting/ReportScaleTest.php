<?php

namespace Tests\Feature\Reporting;

use App\Modules\Reporting\Jobs\GenerateReportExportJob;
use App\Modules\Reporting\Models\ReportExport;
use App\Modules\Reporting\Support\ReportRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\ReportsWorld;
use Tests\TestCase;

class ReportScaleTest extends TestCase
{
    use RefreshDatabase;
    use ReportsWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        Storage::fake('private');
    }

    public function test_ten_thousand_rows_export_to_csv_and_xlsx_with_bounded_memory(): void
    {
        $class = $this->classOf('Year 10');
        $this->bulkEnrol($class, 10000);
        $admin = $this->makeUser('admin');
        $registry = app(ReportRegistry::class);

        foreach (['csv', 'xlsx'] as $format) {
            $export = ReportExport::create([
                'uuid' => (string) Str::uuid(), 'user_id' => $admin->id, 'report_key' => 'student-list', 'format' => $format, 'status' => 'queued',
                'spec' => ['filters' => ['class_id' => (string) $class->id, 'year' => (string) $this->year->id]], 'row_count' => 10000, 'expires_at' => now()->addDays(7),
            ]);

            gc_collect_cycles();
            $before = memory_get_usage(true);
            (new GenerateReportExportJob($export->id))->handle($registry);
            $growth = memory_get_peak_usage(true) - $before;

            $export->refresh();
            $this->assertSame('ready', $export->status, $format);
            $this->assertSame(10000, $export->row_count);
            $rows = $this->readRows(Storage::disk('private')->path($export->file_path), $format);
            $this->assertCount(10001, $rows, "$format: header plus 10,000 rows");
            $this->assertSame('Admission no', ltrim((string) $rows[0][0], "\xEF\xBB\xBF"));
            $this->assertLessThan(64 * 1024 * 1024, $growth, "$format memory growth");
        }
    }

    public function test_the_results_page_and_list_pages_stay_within_their_query_budgets_whatever_the_class_size(): void
    {
        $class = $this->classOf('Year 10');
        $physics = $this->makeSubject('Physics');
        $admin = $this->makeUser('admin');
        $count = function (string $url) use ($admin): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($admin)->get($url)->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };
        $baseline = $count('/reports/exports'); // the shared middleware and shell cost, with no report work
        $results = fn () => $this->reportUrl('results', 'term-results', $this->resultFilters($class->id));
        $list = '/reports/students/student-list?class_id='.$class->id.'&year='.$this->year->id;

        for ($i = 0; $i < 10; $i++) {
            $this->allMarks($this->enrolStudent($class), $physics, 50 + $i);
        }
        $count($results()); // warm caches
        $small = ['results' => $count($results()), 'list' => $count($list)];

        for ($i = 0; $i < 30; $i++) {
            $this->allMarks($this->enrolStudent($class), $physics, 40 + $i);
        }
        $large = ['results' => $count($results()), 'list' => $count($list)];

        // Measured 29 over the shell baseline (the calculation service's own eager loads); the property that matters is that it stays flat.
        $this->assertSame($small, $large, 'query count must not grow with students');
        $this->assertLessThanOrEqual($baseline + 32, $large['results']);
        $this->assertLessThanOrEqual($baseline + 10, $large['list']);
    }
}
