<?php

namespace App\Modules\Homework;

use App\Modules\Homework\Models\HomeworkPost;
use App\Modules\Homework\Policies\HomeworkPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class HomeworkServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/routes.php');
        Gate::policy(HomeworkPost::class, HomeworkPolicy::class);
    }
}
