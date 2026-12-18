<?php

namespace App\Modules\Assessment\Policies;

use App\Models\User;
use App\Modules\Assessment\Models\CpaRating;
use App\Modules\Assessment\Support\MarkAccess;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;

/**
 * Single rows: admin-level only. The page works per class and CPA subject (enterRatings, viewRatings):
 * primary leaders, or a teacher assigned that class and subject. A numeric teacher is assigned other subjects, so is refused.
 */
class CpaRatingPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->adminLevel($user);
    }

    public function view(User $user, CpaRating $rating): bool
    {
        return $this->adminLevel($user);
    }

    public function create(User $user): bool
    {
        return $this->adminLevel($user);
    }

    public function update(User $user, CpaRating $rating): bool
    {
        return $this->adminLevel($user);
    }

    public function enterRatings(User $user, SchoolClass $class, Subject $subject, int $academicYearId): bool
    {
        $class->loadMissing('yearGroup.section');

        return (new MarkAccess($user, $academicYearId))->canEnterPrimary($class, $subject);
    }

    public function viewRatings(User $user, SchoolClass $class, Subject $subject, int $academicYearId): bool
    {
        return $this->enterRatings($user, $class, $subject, $academicYearId);
    }

    private function adminLevel(User $user): bool
    {
        return $user->hasRole(['super_admin', 'admin']) && $user->can('results.save');
    }
}
