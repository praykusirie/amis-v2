<?php

namespace App\Modules\Core\Policies;

use App\Models\User;
use App\Modules\Core\Models\YearGroup;

class YearGroupPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(['super_admin', 'admin']) && $user->can('year_groups.view');
    }

    public function view(User $user, YearGroup $yearGroup): bool
    {
        return $user->hasRole(['super_admin', 'admin']) && $user->can('year_groups.view')
            && $this->canAccessSection($user, $yearGroup->section_id);
    }

    public function create(User $user): bool
    {
        return $user->can('year_groups.manage');
    }

    public function createInSection(User $user, int $sectionId): bool
    {
        return $user->can('year_groups.manage')
            && $this->canAccessSection($user, $sectionId);
    }

    public function update(User $user, YearGroup $yearGroup): bool
    {
        return $user->can('year_groups.manage')
            && $this->canAccessSection($user, $yearGroup->section_id);
    }

    public function delete(User $user, YearGroup $yearGroup): bool
    {
        return $user->can('year_groups.manage')
            && $this->canAccessSection($user, $yearGroup->section_id);
    }

    private function canAccessSection(User $user, int $sectionId): bool
    {
        if ($user->hasRole(['super_admin', 'admin'])) {
            return true;
        }

        return $user->scopedSections()->where('sections.id', $sectionId)->exists();
    }
}
