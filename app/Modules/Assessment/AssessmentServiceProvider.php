<?php

namespace App\Modules\Assessment;

use App\Modules\Assessment\Models\AssessmentScheme;
use App\Modules\Assessment\Models\GradeScale;
use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Assessment\Models\RatingScale;
use App\Modules\Assessment\Policies\AssessmentPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AssessmentServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/routes.php');

        // Child rows (bands, options, versions, components) are reached only through these four.
        foreach ([AssessmentScheme::class, GradeScale::class, RatingScale::class, LevelTermScheme::class] as $model) {
            Gate::policy($model, AssessmentPolicy::class);
        }
    }
}
