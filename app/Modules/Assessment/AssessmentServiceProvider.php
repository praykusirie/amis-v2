<?php

namespace App\Modules\Assessment;

use App\Modules\Assessment\Models\AssessmentScheme;
use App\Modules\Assessment\Models\CommentRule;
use App\Modules\Assessment\Models\CpaRating;
use App\Modules\Assessment\Models\GradeScale;
use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Assessment\Models\NumericScore;
use App\Modules\Assessment\Models\RatingScale;
use App\Modules\Assessment\Models\ReportComment;
use App\Modules\Assessment\Models\ResultCorrection;
use App\Modules\Assessment\Models\ResultRelease;
use App\Modules\Assessment\Models\ResultSnapshot;
use App\Modules\Assessment\Models\SkillRating;
use App\Modules\Assessment\Models\SubjectComment;
use App\Modules\Assessment\Models\YearGroupSchemeDefault;
use App\Modules\Assessment\Policies\AssessmentPolicy;
use App\Modules\Assessment\Policies\CommentPolicy;
use App\Modules\Assessment\Policies\CpaRatingPolicy;
use App\Modules\Assessment\Policies\NumericScorePolicy;
use App\Modules\Assessment\Policies\ResultCorrectionPolicy;
use App\Modules\Assessment\Policies\ResultReleasePolicy;
use App\Modules\Assessment\Policies\ResultSnapshotPolicy;
use App\Modules\Assessment\Policies\SkillRatingPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AssessmentServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/routes.php');

        // Child rows (bands, options, versions, components) are reached only through these.
        foreach ([AssessmentScheme::class, GradeScale::class, RatingScale::class, LevelTermScheme::class, YearGroupSchemeDefault::class] as $model) {
            Gate::policy($model, AssessmentPolicy::class);
        }
        Gate::policy(NumericScore::class, NumericScorePolicy::class);
        Gate::policy(CpaRating::class, CpaRatingPolicy::class);
        Gate::policy(SkillRating::class, SkillRatingPolicy::class);
        Gate::policy(ResultSnapshot::class, ResultSnapshotPolicy::class);
        Gate::policy(ResultRelease::class, ResultReleasePolicy::class);
        Gate::policy(ResultCorrection::class, ResultCorrectionPolicy::class);
        foreach ([CommentRule::class, ReportComment::class, SubjectComment::class] as $model) {
            Gate::policy($model, CommentPolicy::class);
        }
    }
}
