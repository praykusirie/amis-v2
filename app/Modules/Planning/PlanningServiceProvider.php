<?php

namespace App\Modules\Planning;

use App\Modules\Imports\Models\Import;
use App\Modules\Planning\Models\LessonPlan;
use App\Modules\Planning\Models\SchemeRow;
use App\Modules\Planning\Policies\LessonPlanPolicy;
use App\Modules\Planning\Policies\SchemeRowPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class PlanningServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/routes.php');
        Gate::policy(SchemeRow::class, SchemeRowPolicy::class);
        Gate::policy(LessonPlan::class, LessonPlanPolicy::class);
        // A scheme upload is reachable only through the planning routes below, as the uploader's own import.
        Route::bind('schemeImport', fn (string $id) => Import::where('type', 'scheme')->whereKey($id)->firstOrFail());
    }
}
