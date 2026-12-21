<?php

use App\Modules\Assessment\AssessmentServiceProvider;
use App\Modules\Core\CoreServiceProvider;
use App\Modules\Identity\IdentityServiceProvider;
use App\Modules\Imports\ImportsServiceProvider;
use App\Modules\Reporting\ReportingServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    CoreServiceProvider::class,
    AssessmentServiceProvider::class,
    IdentityServiceProvider::class,
    ImportsServiceProvider::class,
    ReportingServiceProvider::class,
];
