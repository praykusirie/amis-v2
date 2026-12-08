<?php

namespace App\Modules\Core\Policies;

use App\Models\User;
use App\Modules\Core\Models\ClassStaff;

class ClassStaffPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('homeroom.assign') || $user->can('homeroom.manage');
    }

    public function create(User $user): bool
    {
        return $user->can('homeroom.assign');
    }

    public function delete(User $user, ClassStaff $classStaff): bool
    {
        return $user->can('homeroom.assign');
    }
}
