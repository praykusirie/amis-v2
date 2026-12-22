<?php

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Models\DailyAttendance;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Dashboard alerts (no SMS). Both read only, a fixed number of queries each, bound constants only.
 * Today counts as a school day for alerts only once it is past config('attendance.alert_after') in Dar es Salaam, so a morning is not a false alarm.
 */
final class AttendanceAlerts
{
    /** The last day that may raise an alert: today once the cut-off has passed, otherwise yesterday. */
    public static function lastAlertDay(?CarbonImmutable $now = null): string
    {
        $now ??= CarbonImmutable::now(SchoolCalendar::TIMEZONE);

        return $now->format('H:i') >= (string) config('attendance.alert_after') ? $now->toDateString() : $now->subDay()->toDateString();
    }

    /**
     * Classes with students and no record at all on a school day, today (after the cut-off) and every earlier school day of the term.
     *
     * @param  Collection<int, SchoolClass>  $classes  with yearGroup.section loaded
     * @return array{total: int, classes: list<array<string, mixed>>}
     */
    public function unrecorded(Collection $classes): array
    {
        $ids = $classes->pluck('id')->map(fn ($id) => (int) $id)->all();
        $end = self::lastAlertDay();
        $term = SchoolCalendar::term(SchoolCalendar::today());
        if ($ids === [] || $term === null) {
            return ['total' => 0, 'classes' => []];
        }
        $days = array_values(array_filter(SchoolDays::between(Carbon::parse($term->start_date)->toDateString(), $end), fn ($d) => $d['academic_year_id'] === $term->academic_year_id));
        if ($days === []) {
            return ['total' => 0, 'classes' => []];
        }

        $enrolments = Enrollment::whereIn('class_id', $ids)->where('academic_year_id', $term->academic_year_id)
            ->where('starts_on', '<=', $end)->toBase()->get(['class_id', 'status', 'starts_on', 'ends_on'])->groupBy('class_id');
        $recorded = DailyAttendance::whereIn('class_id', $ids)->whereBetween('attendance_date', [$days[0]['date'], $end])->toBase()
            ->groupBy('class_id', 'attendance_date')->selectRaw('class_id, attendance_date')->get()
            ->mapToGroups(fn ($r) => [(int) $r->class_id => $r->attendance_date])->map(fn ($dates) => array_flip($dates->all()));

        $found = [];
        foreach ($classes as $class) {
            $rolls = $enrolments->get($class->id, collect());
            $missed = [];
            foreach ($days as $day) {
                if (! isset(($recorded[$class->id] ?? [])[$day['date']]) && $rolls->contains(fn ($e) => AttendanceRoster::covers($e, $day['date']))) {
                    $missed[] = $day['date'];
                }
            }
            if ($missed !== []) {
                $found[] = ['class_id' => $class->id, 'name' => $class->display_name, 'section' => $class->yearGroup->section->name,
                    'days' => count($missed), 'latest' => array_slice(array_reverse($missed), 0, 5), 'includes_today' => in_array(SchoolCalendar::today(), $missed, true)];
            }
        }
        usort($found, fn ($a, $b) => [$b['includes_today'], $b['days']] <=> [$a['includes_today'], $a['days']]);

        return ['total' => count($found), 'classes' => array_slice($found, 0, (int) config('attendance.alert_list_cap'))];
    }

    /**
     * Students marked absent on each of the last N school days. A day with no record, present, late or excused breaks the run; weekends, closures and days outside a term are not in the list.
     *
     * @param  Collection<int, SchoolClass>  $classes  with yearGroup loaded
     * @return array{total: int, days: list<string>, students: list<array<string, mixed>>}
     */
    public function consecutiveAbsences(Collection $classes): array
    {
        $n = (int) config('attendance.consecutive_absences');
        $ids = $classes->pluck('id')->map(fn ($id) => (int) $id)->all();
        $days = array_column(SchoolDays::latest(self::lastAlertDay(), $n), 'date');
        if ($ids === [] || count($days) < $n) {
            return ['total' => 0, 'days' => $days, 'students' => []];
        }

        $hits = DailyAttendance::whereIn('class_id', $ids)->whereIn('attendance_date', $days)->where('status', 'absent')->toBase()
            ->groupBy('student_id')->havingRaw('count(distinct attendance_date) = ?', [$n])->selectRaw('student_id, max(class_id) as class_id')
            ->orderBy('student_id')->get();
        $students = Student::whereIn('id', $hits->pluck('student_id'))->get()->keyBy('id');
        $byClass = $classes->keyBy('id');

        $list = $hits->map(fn ($h) => ['student_id' => (int) $h->student_id, 'name' => $students[$h->student_id]->full_name, 'admission_number' => $students[$h->student_id]->admission_number,
            'class_name' => $byClass[(int) $h->class_id]->display_name, 'days' => $n])->sortBy('name')->values();

        return ['total' => $list->count(), 'days' => $days, 'students' => $list->take((int) config('attendance.alert_list_cap'))->all()];
    }
}
