<?php

namespace App\Modules\Core\Policies;

use App\Models\User;
use App\Modules\Core\Models\ClassStaff;
use App\Modules\Core\Models\SchoolClass;

class ClassStaffPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('homeroom.manage');
    }

    public function viewClass(User $user, SchoolClass $class): bool
    {
        return $user->can('homeroom.manage')
            && $this->canAccessClassSection($user, $class->id);
    }

    public function create(User $user): bool
    {
        return $user->can('homeroom.assign');
    }

    public function delete(User $user, ClassStaff $classStaff): bool
    {
        return $user->can('homeroom.assign')
            && $this->canAccessClassSection($user, $classStaff->class_id);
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
