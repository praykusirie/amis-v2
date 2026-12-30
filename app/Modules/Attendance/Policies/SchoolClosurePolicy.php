<?php

namespace App\Modules\Attendance\Policies;

use App\Models\User;
use App\Modules\Attendance\Models\SchoolClosure;
use App\Modules\Attendance\Support\AttendanceAccess;

/** Everyone who records attendance sees the closures (reception, who only views it, does not); only admin and super_admin change them. */
class SchoolClosurePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('attendance.daily.manage');
    }

    public function create(User $user): bool
    {
        return (new AttendanceAccess($user))->canManageClosures();
    }

    public function delete(User $user, SchoolClosure $closure): bool
    {
        return $this->create($user);
    }
}
