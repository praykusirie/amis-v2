<?php

namespace App\Modules\Planning;

use App\Modules\Planning\Models\SchemeRow;
use App\Modules\Planning\Policies\SchemeRowPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class PlanningServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/routes.php');
        Gate::policy(SchemeRow::class, SchemeRowPolicy::class);
    }
}
