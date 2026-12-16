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
    /** Roles that see all students and guardians regardless of section. */
    private const SCHOOL_WIDE = ['super_admin', 'admin', 'admission_officer', 'accountant'];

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

    /**
     * Whether the user may link a guardian to the given student.
     *
     * - super_admin / admin: always yes.
     * - No sections assigned (non-scoped roles): yes — treat as school-wide.
     * - Heads / deputies: student must be in their sections.
     * - homeroom / assistant: student must be in their class_staff classes.
     */
    public function linkStudent(User $user, Student $student): bool
    {
        if (! $user->can('guardians.manage')) {
            return false;
        }

        if ($user->hasRole(self::SCHOOL_WIDE)) {
            return true;
        }

        if ($user->hasRole(['homeroom_teacher', 'assistant_teacher'])) {
            $classIds = ClassStaff::where('user_id', $user->id)->pluck('class_id');

            return Student::where('id', $student->id)
                ->whereHas('activeEnrollment', fn ($q) => $q->whereIn('class_id', $classIds))
                ->exists();
        }

        $sectionIds = $user->scopedSections()->pluck('sections.id');

        if ($sectionIds->isEmpty()) {
            return false;
        }

        $yearGroupIds = YearGroup::whereIn('section_id', $sectionIds)->pluck('id');
        $classIds = SchoolClass::whereIn('year_group_id', $yearGroupIds)->pluck('id');

        return Student::where('id', $student->id)
            ->whereHas('activeEnrollment', fn ($q) => $q->whereIn('class_id', $classIds))
            ->exists();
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
        if ($user->hasRole(self::SCHOOL_WIDE)) {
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

        // Heads / deputies: section scoping; no sections → no access
        $sectionIds = $user->scopedSections()->pluck('sections.id');

        if ($sectionIds->isEmpty()) {
            return false;
        }

        $yearGroupIds = YearGroup::whereIn('section_id', $sectionIds)->pluck('id');
        $classIds = SchoolClass::whereIn('year_group_id', $yearGroupIds)->pluck('id');

        return Student::whereIn('id', $linkedStudentIds)
            ->whereHas('activeEnrollment', fn ($q) => $q->whereIn('class_id', $classIds))
            ->exists();
    }
}
