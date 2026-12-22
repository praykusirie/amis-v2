<?php

namespace App\Modules\Attendance\Policies;

use App\Models\User;
use App\Modules\Attendance\Support\AttendanceAccess;
use App\Modules\Attendance\Support\StudentHistory;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;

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

    /** One student's history: the viewer must be allowed to open a class the student is on or was recorded in. */
    public function viewHistory(User $user, Student $student): bool
    {
        return $user->is_active && $user->can('attendance.daily.view') && StudentHistory::canView($user, $student);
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
