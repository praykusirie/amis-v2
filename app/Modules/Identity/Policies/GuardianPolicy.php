<?php

namespace App\Modules\Identity\Policies;

use App\Models\User;
use App\Modules\Core\Models\ClassStaff;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\YearGroup;
use App\Modules\Identity\Models\Guardian;

class GuardianPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('guardians.view');
    }

    public function view(User $user, Guardian $guardian): bool
    {
        if (! $user->can('guardians.view')) {
            return false;
        }

        return $this->canSeeGuardian($user, $guardian);
    }

    public function create(User $user): bool
    {
        return $user->can('guardians.manage');
    }

    public function update(User $user, Guardian $guardian): bool
    {
        if (! $user->can('guardians.manage')) {
            return false;
        }

        return $this->canSeeGuardian($user, $guardian);
    }

    public function delete(User $user, Guardian $guardian): bool
    {
        if (! $user->can('guardians.manage')) {
            return false;
        }

        return $this->canSeeGuardian($user, $guardian);
    }

    /**
     * Whether the user can see/act on a guardian.
     *
     * - super_admin / admin: always yes.
     * - Unlinked guardian (no students): only the creator or admin/super_admin.
     * - Heads/deputies: guardian must be linked to a student in their sections.
     * - homeroom/assistant: guardian must be linked to a student in their class_staff classes.
     */
    private function canSeeGuardian(User $user, Guardian $guardian): bool
    {
        if ($user->hasRole(['super_admin', 'admin'])) {
            return true;
        }

        $linkedStudentIds = $guardian->students()->pluck('students.id');

        // Unlinked guardian: only its creator can see it
        if ($linkedStudentIds->isEmpty()) {
            return $guardian->created_by === $user->id;
        }

        // homeroom / assistant: class_staff scoping
        if ($user->hasRole(['homeroom_teacher', 'assistant_teacher'])) {
            $classIds = ClassStaff::where('user_id', $user->id)->pluck('class_id');

            return Student::whereIn('id', $linkedStudentIds)
                ->whereHas('activeEnrollment', fn ($q) => $q->whereIn('class_id', $classIds))
                ->exists();
        }

        // Heads / deputies: section scoping
        $sectionIds = $user->sections()->pluck('sections.id');
        $yearGroupIds = YearGroup::whereIn('section_id', $sectionIds)->pluck('id');
        $classIds = SchoolClass::whereIn('year_group_id', $yearGroupIds)->pluck('id');

        return Student::whereIn('id', $linkedStudentIds)
            ->whereHas('activeEnrollment', fn ($q) => $q->whereIn('class_id', $classIds))
            ->exists();
    }
}
