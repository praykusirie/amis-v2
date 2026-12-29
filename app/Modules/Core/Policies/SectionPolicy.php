<?php

namespace App\Modules\Core\Policies;

use App\Models\User;
use App\Modules\Core\Models\Section;

class SectionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(['super_admin', 'admin']) && $user->can('sections.view');
    }

    public function view(User $user, Section $section): bool
    {
        return $user->hasRole(['super_admin', 'admin']) && $user->can('sections.view');
    }

    public function create(User $user): bool
    {
        return $user->can('sections.manage');
    }

    public function update(User $user, Section $section): bool
    {
        return $user->can('sections.manage');
    }

    public function delete(User $user, Section $section): bool
    {
        return $user->can('sections.manage');
    }
}
