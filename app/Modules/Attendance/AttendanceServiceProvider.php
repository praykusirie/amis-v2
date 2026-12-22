<?php

namespace App\Modules\Attendance;

use App\Modules\Attendance\Models\DailyAttendance;
use App\Modules\Attendance\Models\SchoolClosure;
use App\Modules\Attendance\Policies\AttendancePolicy;
use App\Modules\Attendance\Policies\SchoolClosurePolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AttendanceServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/routes.php');

        Gate::policy(DailyAttendance::class, AttendancePolicy::class);
        Gate::policy(SchoolClosure::class, SchoolClosurePolicy::class);
    }
}
