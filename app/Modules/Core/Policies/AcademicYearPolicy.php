<?php

namespace App\Modules\Core\Policies;

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;

class AcademicYearPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('academic_years.view');
    }

    public function view(User $user, AcademicYear $academicYear): bool
    {
        return $user->can('academic_years.view');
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
