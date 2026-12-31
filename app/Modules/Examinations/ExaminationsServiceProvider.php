<?php

namespace App\Modules\Examinations;

use App\Modules\Examinations\Models\ExaminationExcuseRequest;
use App\Modules\Examinations\Models\ExaminationSubmission;
use App\Modules\Examinations\Models\ExaminationWindow;
use App\Modules\Examinations\Policies\ExaminationExcuseRequestPolicy;
use App\Modules\Examinations\Policies\ExaminationSubmissionPolicy;
use App\Modules\Examinations\Policies\ExaminationWindowPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class ExaminationsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/routes.php');
        Gate::policy(ExaminationSubmission::class, ExaminationSubmissionPolicy::class);
        Gate::policy(ExaminationExcuseRequest::class, ExaminationExcuseRequestPolicy::class);
        Gate::policy(ExaminationWindow::class, ExaminationWindowPolicy::class);
    }
}
