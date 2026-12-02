<?php

namespace App\Modules\Core;

use App\Modules\Core\Models\Section;
use App\Modules\Core\Policies\SectionPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class CoreServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/routes.php');

        Gate::policy(Section::class, SectionPolicy::class);
    }
}
