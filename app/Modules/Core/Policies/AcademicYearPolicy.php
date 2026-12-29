<?php

namespace App\Modules\Core\Policies;

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;

class AcademicYearPolicy
{
    public function viewAny(User $user): bool
    {
        // Admins, and the leaders who open and close their level's terms on this page (level_terms.manage).
        return $user->can('academic_years.view') && ($user->hasRole(['super_admin', 'admin']) || $user->can('level_terms.manage'));
    }

    public function view(User $user, AcademicYear $academicYear): bool
    {
        // Admins, and the leaders who open and close their level's terms on this page (level_terms.manage).
        return $user->can('academic_years.view') && ($user->hasRole(['super_admin', 'admin']) || $user->can('level_terms.manage'));
    }

    public function create(User $user): bool
    {
        return $user->can('academic_years.manage');
    }

    public function update(User $user, AcademicYear $academicYear): bool
    {
        return $user->can('academic_years.manage');
    }

    public function delete(User $user, AcademicYear $academicYear): bool
    {
        return $user->can('academic_years.manage');
    }
}
