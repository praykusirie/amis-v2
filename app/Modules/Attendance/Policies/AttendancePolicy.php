<?php

namespace App\Modules\Attendance\Policies;

use App\Models\User;
use App\Modules\Attendance\Support\AttendanceAccess;
use App\Modules\Core\Models\SchoolClass;

/** The register page works per class. Every answer comes from AttendanceAccess, the same place the class list is built. */
class AttendancePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('attendance.daily.view');
    }

    /** @param  SchoolClass  $class  with yearGroup.section loaded */
    public function viewRegister(User $user, SchoolClass $class): bool
    {
        $class->loadMissing('yearGroup.section');

        return (new AttendanceAccess($user))->canView($class);
    }

    public function record(User $user, SchoolClass $class): bool
    {
        $class->loadMissing('yearGroup.section');

        return (new AttendanceAccess($user))->canRecord($class);
    }

    public function clear(User $user, SchoolClass $class): bool
    {
        return $this->record($user, $class);
    }

    /** Bring a cleared register back: the trash right AND the right to record that class. */
    public function restore(User $user, SchoolClass $class): bool
    {
        return $user->can('trash.restore') && $this->record($user, $class);
    }

    public function correct(User $user, SchoolClass $class): bool
    {
        return (new AttendanceAccess($user))->canCorrectPast();
    }
}
