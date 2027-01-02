<?php

namespace App\Modules\Identity\Support;

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\ClassStaff;
use App\Modules\Core\Models\TeacherAssignment;

/**
 * What a person still works on inside each section: class staff rows (homeroom, assistant) and this year's subject assignments.
 * A manager may not take a section away while any of these remain, because marks entry and class lists would break without a word.
 */
final class SectionAssignments
{
    /** @return array<int, int> section id => number of class and subject assignments */
    public static function counts(User $user): array
    {
        $yearId = AcademicYear::where('is_current', true)->value('id');

        $sectionIds = fn ($query) => $query
            ->join('classes', 'classes.id', '=', 'class_id')
            ->join('year_groups', 'year_groups.id', '=', 'classes.year_group_id')
            ->pluck('year_groups.section_id');

        $staff = $sectionIds(ClassStaff::query()->where('class_staff.user_id', $user->id));
        $assigned = $yearId === null
            ? collect()
            : $sectionIds(TeacherAssignment::query()->where('teacher_assignments.user_id', $user->id)->where('teacher_assignments.academic_year_id', $yearId));

        $counts = [];
        foreach ($staff->merge($assigned) as $sectionId) {
            $counts[(int) $sectionId] = ($counts[(int) $sectionId] ?? 0) + 1;
        }

        return $counts;
    }

    /** The sentence shown when a section cannot be taken away, or null when nothing blocks it. */
    public static function blockedText(string $personName, string $sectionName, int $count): ?string
    {
        if ($count === 0) {
            return null;
        }

        $what = $count === 1 ? '1 class or subject assignment' : "{$count} class or subject assignments";

        return "{$personName} still has {$what} in {$sectionName}. Remove those first.";
    }
}
