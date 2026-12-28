<?php

namespace Tests\Feature\Reporting;

use App\Modules\Assessment\Services\ResolveTermScheme;
use App\Modules\Assessment\Support\MarkRoster;
use App\Modules\Reporting\Jobs\GenerateClassReportCardsJob;
use App\Modules\Reporting\Models\ReportCardBatch;
use Database\Seeders\ReportingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ReportsWorld;
use Tests\TestCase;

/** The real (sync) queue in tests: a run that requeues itself must carry on through the requeues, not stop at the lock. */
class ReportCardSyncRunTest extends TestCase
{
    use RefreshDatabase;
    use ReportsWorld;

    public function test_a_run_with_no_budget_left_continues_through_its_requeues_on_the_sync_queue(): void
    {
        $this->worldSetUp();
        $this->seed(ReportingSeeder::class);
        Storage::fake('private');
        $this->openCards();
        app(ResolveTermScheme::class)->createForTerm($this->term, 'test');
        $class = $this->classOf('Year 10');
        $this->enrolStudent($class);
        $this->enrolStudent($class);
        $this->enrolStudent($class);
        $admin = $this->makeUser('admin');
        // Created without running (the default budget would finish it in one go), then run with a budget of zero: one card per run.
        $batch = ReportCardBatch::factory()->create(['class_id' => $class->id, 'section_id' => $class->yearGroup->section_id, 'level_term_id' => $this->term->id, 'requested_by' => $admin->id]);
        foreach (MarkRoster::classStudentIds($class, $this->year->id) as $id) {
            $batch->items()->create(['student_id' => $id]);
        }
        $batch->update(['total' => 3]);

        GenerateClassReportCardsJob::dispatchSync($batch->id, 0);

        $this->assertSame(['done', 3], [$batch->fresh()->status, $batch->fresh()->done]);
    }
}
