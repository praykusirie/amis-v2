<?php

namespace App\Modules\Core\Support;

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\ClassStaff;
use App\Modules\Core\Models\TeacherAssignment;
use Illuminate\Support\Collection;

/** Which classes a person belongs to: class staff (homeroom, assistant) or a subject assignment this academic year. */
final class LinkedClasses
{
    /** Roles that see every class of their sections, not only their own. */
    public const LEADER_ROLES = ['super_admin', 'admin', 'head_of_primary', 'head_of_secondary', 'deputy_lower_secondary', 'deputy_upper_secondary'];

    public static function isLeader(User $user): bool
    {
        return $user->hasRole(self::LEADER_ROLES);
    }

    /** @return Collection<int, int> */
    public static function ids(User $user): Collection
    {
        $staff = ClassStaff::where('user_id', $user->id)->pluck('class_id');
        $yearId = AcademicYear::where('is_current', true)->value('id');
        $assigned = $yearId === null
            ? collect()
            : TeacherAssignment::where('user_id', $user->id)->where('academic_year_id', $yearId)->pluck('class_id');

        return $staff->merge($assigned)->map(fn ($id) => (int) $id)->unique()->values();
    }

    public static function includes(User $user, int $classId): bool
    {
        return self::ids($user)->contains($classId);
    }
}
