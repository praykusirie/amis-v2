<?php

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Models\DailyAttendance;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Term;
use Illuminate\Support\Carbon;

/**
 * What the register says a student's term day totals are (the v1 rule). Pure reads, a fixed number of queries however many students.
 * days_of_school = school days of the term on which the student was on a roster and that roster's class had at least one record.
 * days_absent = those days on which the student's own status is an ABSENT status. Late counts as present and excused is not absent: change it here only.
 */
final class TermTotals
{
    /** The one place that says which register statuses are a day absent. */
    public const ABSENT_STATUSES = ['absent'];

    /** @return list<int> everyone on this class's roll at some point of the term */
    public static function studentIds(SchoolClass $class, Term $term): array
    {
        return Enrollment::where('class_id', $class->id)->where('academic_year_id', $term->academic_year_id)
            ->where('starts_on', '<=', self::day($term->end_date))
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', self::day($term->start_date)))
            ->distinct()->pluck('student_id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * @param  list<int>  $studentIds
     * @return array<int, array{days_of_school: int, days_absent: int}> by student id
     */
    public static function compute(Term $term, array $studentIds): array
    {
        $totals = array_fill_keys($studentIds, ['days_of_school' => 0, 'days_absent' => 0]);
        $days = array_values(array_filter(
            SchoolDays::between(self::day($term->start_date), min(self::day($term->end_date), SchoolCalendar::today())),
            fn (array $d) => $d['term_id'] === $term->id,
        ));
        if ($days === [] || $studentIds === []) {
            return $totals;
        }

        $enrolments = Enrollment::whereIn('student_id', $studentIds)->where('academic_year_id', $term->academic_year_id)
            ->toBase()->get(['student_id', 'class_id', 'status', 'starts_on', 'ends_on'])->groupBy('student_id');
        $classIds = $enrolments->flatten(1)->pluck('class_id')->unique()->values()->all();

        $recorded = [];
        foreach (DailyAttendance::where('term_id', $term->id)->whereIn('class_id', $classIds)->toBase()->distinct()->get(['class_id', 'attendance_date']) as $r) {
            $recorded[$r->class_id.'|'.$r->attendance_date] = true;
        }
        $absent = [];
        foreach (DailyAttendance::where('term_id', $term->id)->whereIn('student_id', $studentIds)->whereIn('status', self::ABSENT_STATUSES)->toBase()->get(['student_id', 'attendance_date']) as $r) {
            $absent[$r->student_id.'|'.$r->attendance_date] = true;
        }

        foreach ($studentIds as $id) {
            $mine = $enrolments->get($id, collect());
            foreach ($days as $day) {
                $date = $day['date'];
                $on = $mine->first(fn ($e) => AttendanceRoster::covers($e, $date));
                if ($on !== null && isset($recorded[$on->class_id.'|'.$date])) {
                    $totals[$id]['days_of_school']++;
                    if (isset($absent[$id.'|'.$date])) {
                        $totals[$id]['days_absent']++;
                    }
                }
            }
        }

        return $totals;
    }

    /** @param  \DateTimeInterface|string  $date */
    private static function day(mixed $date): string
    {
        return Carbon::parse($date)->toDateString();
    }
}
