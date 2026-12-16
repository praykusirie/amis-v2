<?php

namespace App\Modules\Core\Policies;

use App\Models\User;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\TeacherAssignment;

class TeacherAssignmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('teaching_load.manage');
    }

    public function viewClass(User $user, SchoolClass $class): bool
    {
        return $user->can('teaching_load.manage')
            && $this->canAccessClassSection($user, $class->id);
    }

    public function create(User $user): bool
    {
        return $user->can('teaching_load.manage');
    }

    public function delete(User $user, TeacherAssignment $assignment): bool
    {
        return $user->can('teaching_load.manage')
            && $this->canAccessClassSection($user, $assignment->class_id);
    }

    private function canAccessClassSection(User $user, int $classId): bool
    {
        if ($user->hasRole(['super_admin', 'admin'])) {
            return true;
        }

        $userSectionIds = $user->scopedSections()->pluck('sections.id');

        if ($userSectionIds->isEmpty()) {
            return false;
        }

        $classSectionId = SchoolClass::with('yearGroup')
            ->find($classId)
            ?->yearGroup
            ?->section_id;

        return $classSectionId !== null && $userSectionIds->contains($classSectionId);
    }
}
