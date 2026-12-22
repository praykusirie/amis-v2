<?php

namespace App\Modules\Attendance;

use App\Modules\Attendance\Console\PurgeTrashCommand;
use App\Modules\Attendance\Models\DailyAttendance;
use App\Modules\Attendance\Models\ReportAttendance;
use App\Modules\Attendance\Models\SchoolClosure;
use App\Modules\Attendance\Policies\AttendancePolicy;
use App\Modules\Attendance\Policies\ReportAttendancePolicy;
use App\Modules\Attendance\Policies\SchoolClosurePolicy;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AttendanceServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/routes.php');

        $this->commands([PurgeTrashCommand::class]);
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->command('attendance:purge-trash')->dailyAt('03:45'));

        Gate::policy(DailyAttendance::class, AttendancePolicy::class);
        Gate::policy(SchoolClosure::class, SchoolClosurePolicy::class);
        Gate::policy(ReportAttendance::class, ReportAttendancePolicy::class);
    }
}
