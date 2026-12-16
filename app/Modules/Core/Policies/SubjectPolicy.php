<?php

namespace App\Modules\Core\Policies;

use App\Models\User;
use App\Modules\Core\Models\Subject;

class SubjectPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('subjects.manage');
    }

    public function create(User $user): bool
    {
        return $user->can('subjects.manage');
    }

    public function update(User $user, Subject $subject): bool
    {
        return $user->can('subjects.manage') && $this->canAccessSection($user, $subject->section_id);
    }

    public function delete(User $user, Subject $subject): bool
    {
        return $user->can('subjects.manage') && $this->canAccessSection($user, $subject->section_id);
    }

    private function canAccessSection(User $user, int $sectionId): bool
    {
        if ($user->hasRole(['super_admin', 'admin'])) {
            return true;
        }

        $userSectionIds = $user->scopedSections()->pluck('sections.id');

        if ($userSectionIds->isEmpty()) {
            return false;
        }

        return $userSectionIds->contains($sectionId);
    }
}
