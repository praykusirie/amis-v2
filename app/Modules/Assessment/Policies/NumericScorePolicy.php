<?php

namespace App\Modules\Assessment\Policies;

use App\Models\User;
use App\Modules\Assessment\Models\NumericScore;
use App\Modules\Assessment\Support\MarkAccess;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;

/** Single rows: admin-level only. The grid works per class and subject (enterMarks, viewMarks). No deletes. */
class NumericScorePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->adminLevel($user);
    }

    public function view(User $user, NumericScore $score): bool
    {
        return $this->adminLevel($user);
    }

    public function create(User $user): bool
    {
        return $this->adminLevel($user);
    }

    public function update(User $user, NumericScore $score): bool
    {
        return $this->adminLevel($user);
    }

    public function enterMarks(User $user, SchoolClass $class, Subject $subject, int $academicYearId): bool
    {
        $class->loadMissing('yearGroup.section');

        return (new MarkAccess($user, $academicYearId))->canEnter($class, $subject);
    }

    public function viewMarks(User $user, SchoolClass $class, Subject $subject, int $academicYearId): bool
    {
        $class->loadMissing('yearGroup.section');

        return (new MarkAccess($user, $academicYearId))->canView($class, $subject);
    }

    public function markAbsence(User $user, SchoolClass $class, int $academicYearId): bool
    {
        $class->loadMissing('yearGroup.section');

        return (new MarkAccess($user, $academicYearId))->canMarkAbsence($class);
    }

    private function adminLevel(User $user): bool
    {
        return $user->hasRole(['super_admin', 'admin']) && $user->can('results.save');
    }
}
