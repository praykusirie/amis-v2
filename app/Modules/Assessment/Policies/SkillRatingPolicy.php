<?php

namespace App\Modules\Assessment\Policies;

use App\Models\User;
use App\Modules\Assessment\Models\SkillRating;
use App\Modules\Assessment\Support\MarkAccess;
use App\Modules\Core\Models\SchoolClass;

/**
 * Single rows: admin-level only. The page works per Early Years class (enterRatings, viewRatings):
 * the primary leaders, or the homeroom or assistant of that class. A subject teacher is refused.
 */
class SkillRatingPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->adminLevel($user);
    }

    public function view(User $user, SkillRating $rating): bool
    {
        return $this->adminLevel($user);
    }

    public function create(User $user): bool
    {
        return $this->adminLevel($user);
    }

    public function update(User $user, SkillRating $rating): bool
    {
        return $this->adminLevel($user);
    }

    public function enterRatings(User $user, SchoolClass $class, int $academicYearId): bool
    {
        $class->loadMissing('yearGroup.section');

        return (new MarkAccess($user, $academicYearId))->canRateSkills($class);
    }

    public function viewRatings(User $user, SchoolClass $class, int $academicYearId): bool
    {
        return $this->enterRatings($user, $class, $academicYearId);
    }

    private function adminLevel(User $user): bool
    {
        return $user->hasRole(['super_admin', 'admin']) && $user->can('results.save');
    }
}
