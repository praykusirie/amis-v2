<?php

namespace App\Modules\Imports;

use App\Modules\Imports\Jobs\CleanupOldImportsJob;
use App\Modules\Imports\Models\Import;
use App\Modules\Imports\Policies\ImportPolicy;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class ImportsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/routes.php');

        Gate::policy(Import::class, ImportPolicy::class);
        // Scheme uploads belong to the planning screens; the shared imports.* routes can never reach one (404, even for a super admin).
        Route::bind('import', fn (string $id) => Import::where('type', '!=', 'scheme')->whereKey($id)->firstOrFail());

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->job(CleanupOldImportsJob::class)->dailyAt('03:00');
        });
    }
}
