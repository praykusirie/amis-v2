<?php

namespace App\Modules\Imports;

use App\Modules\Imports\Jobs\CleanupOldImportsJob;
use App\Modules\Imports\Models\Import;
use App\Modules\Imports\Policies\ImportPolicy;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class ImportsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/routes.php');

        Gate::policy(Import::class, ImportPolicy::class);

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->job(CleanupOldImportsJob::class)->dailyAt('03:00');
        });
    }
}
