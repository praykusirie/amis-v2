<?php

namespace App\Modules\Attendance\Policies;

use App\Models\User;
use App\Modules\Attendance\Support\AttendanceAccess;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;

/** Term totals follow the register: whoever may open a class sees its totals, whoever may record it may sync and edit them. Answers come from AttendanceAccess. */
class ReportAttendancePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('attendance.daily.view');
    }

    /** @param  SchoolClass  $class  with yearGroup.section loaded */
    public function view(User $user, SchoolClass $class): bool
    {
        $class->loadMissing('yearGroup.section');

        return (new AttendanceAccess($user))->canView($class);
    }

    public function sync(User $user, SchoolClass $class): bool
    {
        $class->loadMissing('yearGroup.section');

        return (new AttendanceAccess($user))->canRecord($class);
    }

    /** Same right as syncing, and the action also needs the reason. */
    public function edit(User $user, SchoolClass $class): bool
    {
        return $this->sync($user, $class);
    }

    /** A whole section is queued only by someone who may record every active class in it (admin, its head, its deputy). */
    public function syncSection(User $user, Section $section): bool
    {
        $classes = SchoolClass::with('yearGroup.section')->where('is_active', true)->whereHas('yearGroup', fn ($q) => $q->where('section_id', $section->id))->get();
        $access = new AttendanceAccess($user);

        return $classes->isNotEmpty() && $classes->every(fn (SchoolClass $c) => $access->canRecord($c));
    }
}
