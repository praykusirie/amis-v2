<?php

use App\Modules\Assessment\AssessmentServiceProvider;
use App\Modules\Attendance\AttendanceServiceProvider;
use App\Modules\Core\CoreServiceProvider;
use App\Modules\Examinations\ExaminationsServiceProvider;
use App\Modules\Homework\HomeworkServiceProvider;
use App\Modules\Identity\IdentityServiceProvider;
use App\Modules\Imports\ImportsServiceProvider;
use App\Modules\Planning\PlanningServiceProvider;
use App\Modules\Portal\PortalServiceProvider;
use App\Modules\Reporting\ReportingServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    CoreServiceProvider::class,
    AssessmentServiceProvider::class,
    AttendanceServiceProvider::class,
    IdentityServiceProvider::class,
    ImportsServiceProvider::class,
    ReportingServiceProvider::class,
    PortalServiceProvider::class,
    PlanningServiceProvider::class,
    HomeworkServiceProvider::class,
    ExaminationsServiceProvider::class,
];
