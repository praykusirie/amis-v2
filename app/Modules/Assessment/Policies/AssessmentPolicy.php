<?php

namespace App\Modules\Assessment\Policies;

use App\Models\User;
use App\Modules\Assessment\Models\AssessmentScheme;
use App\Modules\Assessment\Models\GradeScale;
use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Assessment\Models\RatingScale;
use App\Modules\Core\Models\Section;

/** Schemes, scales and term links: `settings.manage`, in the user's own sections. Nothing is ever deleted. */
class AssessmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('settings.manage');
    }

    public function create(User $user, ?Section $section = null): bool
    {
        return $this->viewAny($user) && ($section === null || $this->inSection($user, $section->id));
    }

    public function update(User $user, AssessmentScheme|GradeScale|RatingScale|LevelTermScheme $model): bool
    {
        return $this->viewAny($user) && $this->inSection($user, $model->sectionId());
    }

    private function inSection(User $user, int $sectionId): bool
    {
        return $user->hasRole(['super_admin', 'admin'])
            || $user->scopedSections()->pluck('sections.id')->contains($sectionId);
    }
}
