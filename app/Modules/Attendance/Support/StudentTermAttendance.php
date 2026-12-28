<?php

namespace App\Modules\Attendance\Support;

use App\Models\User;
use App\Modules\Attendance\Models\DailyAttendance;
use App\Modules\Core\Models\Student;

/**
 * One student's attendance in the term running today, for the profile ring. Counts only rows in classes
 * the viewer may open, writes nothing and logs nothing. Late counts as present; excused is shown apart.
 */
final class StudentTermAttendance
{
    /**
     * @return array{term: string, total: int, present: int, late: int, absent: int, excused: int, rate: int|null}|null
     *                                                                                                                  null when no term runs today
     */
    public function summary(User $user, Student $student): ?array
    {
        $term = SchoolCalendar::term(SchoolCalendar::today());
        if ($term === null) {
            return null;
        }

        $classIds = (new AttendanceAccess($user))->classes()->pluck('id')->all();
        $counts = DailyAttendance::query()
            ->where('student_id', $student->id)
            ->where('term_id', $term->id)
            ->whereIn('class_id', $classIds)
            ->toBase()
            ->selectRaw('status, count(*) as n')
            ->groupBy('status')
            ->pluck('n', 'status');

        $present = (int) ($counts['present'] ?? 0);
        $late = (int) ($counts['late'] ?? 0);
        $absent = (int) ($counts['absent'] ?? 0);
        $excused = (int) ($counts['excused'] ?? 0);
        $total = $present + $late + $absent + $excused;

        return [
            'term' => $term->name,
            'total' => $total,
            'present' => $present,
            'late' => $late,
            'absent' => $absent,
            'excused' => $excused,
            'rate' => $total === 0 ? null : (int) round(($present + $late) / $total * 100),
        ];
    }
}
