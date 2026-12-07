<?php

namespace App\Modules\Core;

use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Policies\AcademicYearPolicy;
use App\Modules\Core\Policies\LevelTermPolicy;
use App\Modules\Core\Policies\SectionPolicy;
use App\Modules\Core\Policies\TermPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class CoreServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/routes.php');

        Gate::policy(Section::class, SectionPolicy::class);
        Gate::policy(AcademicYear::class, AcademicYearPolicy::class);
        Gate::policy(Term::class, TermPolicy::class);
        Gate::policy(LevelTerm::class, LevelTermPolicy::class);
    }
}
