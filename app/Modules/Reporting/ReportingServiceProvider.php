<?php

namespace App\Modules\Reporting;

use App\Modules\Core\Models\Setting;
use App\Modules\Reporting\Console\PurgeExpiredZipsCommand;
use App\Modules\Reporting\Contracts\ReportDefinition;
use App\Modules\Reporting\Jobs\CleanupExpiredReportExportsJob;
use App\Modules\Reporting\Models\ReportAsset;
use App\Modules\Reporting\Models\ReportCard;
use App\Modules\Reporting\Models\ReportCardBatch;
use App\Modules\Reporting\Models\ReportCardTerm;
use App\Modules\Reporting\Models\ReportExport;
use App\Modules\Reporting\Policies\ReportAssetPolicy;
use App\Modules\Reporting\Policies\ReportCardBatchPolicy;
use App\Modules\Reporting\Policies\ReportCardPolicy;
use App\Modules\Reporting\Policies\ReportCardTermPolicy;
use App\Modules\Reporting\Policies\ReportExportPolicy;
use App\Modules\Reporting\Policies\ReportPolicy;
use App\Modules\Reporting\Policies\ReportSettingPolicy;
use App\Modules\Reporting\Reports\AssessmentAbsences;
use App\Modules\Reporting\Reports\AttendanceRegisterRange;
use App\Modules\Reporting\Reports\AttendanceSnapshotByDate;
use App\Modules\Reporting\Reports\MarksSheet;
use App\Modules\Reporting\Reports\StudentAttendanceHistory;
use App\Modules\Reporting\Reports\StudentList;
use App\Modules\Reporting\Reports\TeachingAssignments;
use App\Modules\Reporting\Reports\TermResults;
use App\Modules\Reporting\Support\ReportRegistry;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class ReportingServiceProvider extends ServiceProvider
{
    /** One line per report. A new report is a definition class plus its line here. */
    public const REPORTS = [TermResults::class, MarksSheet::class, AssessmentAbsences::class, AttendanceRegisterRange::class, AttendanceSnapshotByDate::class, StudentAttendanceHistory::class, StudentList::class, TeachingAssignments::class];

    public function register(): void
    {
        $this->app->singleton(ReportRegistry::class, fn ($app) => new ReportRegistry(array_map(fn (string $class) => $app->make($class), self::REPORTS)));
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/routes.php');

        Gate::policy(ReportDefinition::class, ReportPolicy::class);
        Gate::policy(ReportExport::class, ReportExportPolicy::class);
        Gate::policy(ReportAsset::class, ReportAssetPolicy::class);
        Gate::policy(ReportCard::class, ReportCardPolicy::class);
        Gate::policy(ReportCardBatch::class, ReportCardBatchPolicy::class);
        Gate::policy(ReportCardTerm::class, ReportCardTermPolicy::class);
        Gate::policy(Setting::class, ReportSettingPolicy::class);

        $this->commands([PurgeExpiredZipsCommand::class]);
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->job(CleanupExpiredReportExportsJob::class)->dailyAt('03:30');
            $schedule->command('report-cards:purge-zips')->dailyAt('03:50');
        });
    }
}
