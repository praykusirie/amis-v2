<?php

namespace App\Modules\Core\Policies;

use App\Models\User;
use App\Modules\Core\Models\SchoolClass;

class ClassPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('classes.view');
    }

    public function view(User $user, SchoolClass $class): bool
    {
        return $user->can('classes.view')
            && $this->canAccessSection($user, $class->yearGroup->section_id);
    }

    public function create(User $user): bool
    {
        return $user->can('classes.manage');
    }

    public function createInYearGroup(User $user, int $sectionId): bool
    {
        return $user->can('classes.manage')
            && $this->canAccessSection($user, $sectionId);
    }

    public function update(User $user, SchoolClass $class): bool
    {
        return $user->can('classes.manage')
            && $this->canAccessSection($user, $class->yearGroup->section_id);
    }

    public function delete(User $user, SchoolClass $class): bool
    {
        return $user->can('classes.manage')
            && $this->canAccessSection($user, $class->yearGroup->section_id);
    }

    private function canAccessSection(User $user, int $sectionId): bool
    {
        if ($user->hasRole(['super_admin', 'admin'])) {
            return true;
        }

        return $user->scopedSections()->where('sections.id', $sectionId)->exists();
    }
}
