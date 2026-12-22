<?php

namespace App\Modules\Attendance\Support;

use App\Models\User;
use App\Modules\Attendance\Models\DailyAttendance;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\SchoolClass;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Counts for the dashboard. Every method runs a fixed number of queries however many classes or days there are.
 * Only bound values reach SQL: the dates and ids come from our own validated code, and the aggregates are constant text.
 * % present is present / students on the roll, rounded to a whole number (as v1 did), so late and excused do not count as present.
 */
final class AttendanceSnapshot
{
    /**
     * All the given classes on one date.
     *
     * @param  Collection<int, SchoolClass>  $classes  with yearGroup.section loaded
     * @return array{state: string, message: ?string, rows: list<array<string, mixed>>, totals: array<string, mixed>}
     */
    public function day(Collection $classes, string $date): array
    {
        $empty = fn (string $state, ?string $message) => ['state' => $state, 'message' => $message, 'rows' => [], 'totals' => self::totals([])];
        if ($date > SchoolCalendar::today()) {
            return $empty('future', 'That day has not happened yet.');
        }
        $term = SchoolCalendar::term($date);
        if ($term === null) {
            return $empty('no_term', 'No open term for this date.');
        }
        $off = SchoolCalendar::offReason($date);
        if ($off !== null) {
            return $empty('non_school', $off === 'weekend' ? 'This day is a '.Carbon::parse($date)->format('l').'. There is no register.' : 'The school is closed this day. There is no register.');
        }
        $ids = $classes->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($ids === []) {
            return $empty('ready', null);
        }

        $students = AttendanceRoster::onRoll($ids, $term->academic_year_id, $date)->toBase()
            ->groupBy('class_id')->selectRaw('class_id, count(distinct student_id) as n')->pluck('n', 'class_id');
        $groups = DailyAttendance::whereIn('class_id', $ids)->where('attendance_date', $date)->toBase()
            ->groupBy('class_id', 'status', 'recorded_by')->selectRaw('class_id, status, recorded_by, count(*) as n, max(updated_at) as last_at')->get();
        $names = User::whereIn('id', $groups->pluck('recorded_by')->filter()->unique()->values())->pluck('name', 'id');

        $rows = $classes->map(function (SchoolClass $class) use ($students, $groups, $names) {
            $mine = $groups->where('class_id', $class->id);
            $counts = array_fill_keys(DailyAttendance::STATUSES, 0);
            foreach ($mine as $g) {
                $counts[$g->status] += (int) $g->n;
            }
            $total = (int) ($students[$class->id] ?? 0);
            $recorders = $mine->whereNotNull('recorded_by')->groupBy('recorded_by')->map(fn ($g) => $g->max('last_at'))->sortDesc()->keys()
                ->map(fn ($id) => $names[$id] ?? null)->filter()->values();
            $last = $mine->max('last_at');

            return self::row($class->id, $class->display_name, $class->yearGroup->section->name, $total, $counts)
                + ['recorded_by' => $recorders->isEmpty() ? null : $recorders->take(2)->implode(', ').($recorders->count() > 2 ? ' +'.($recorders->count() - 2) : ''), 'updated_at' => $last ? Carbon::parse($last)->toIso8601String() : null];
        })->all();

        return ['state' => 'ready', 'message' => null, 'rows' => $rows, 'totals' => self::totals($rows)];
    }

    /**
     * Each school day of a range, for all the given classes together. Two queries for the days' terms and closures, one for the enrolments, one for the counts.
     *
     * @param  Collection<int, SchoolClass>  $classes
     * @return array{rows: list<array<string, mixed>>, totals: array<string, mixed>}
     */
    public function range(Collection $classes, string $from, string $to): array
    {
        $days = SchoolDays::between($from, min($to, SchoolCalendar::today()));
        $ids = $classes->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($days === [] || $ids === []) {
            return ['rows' => [], 'totals' => self::totals([])];
        }
        $first = $days[0]['date'];
        $last = $days[array_key_last($days)]['date'];

        $enrolments = Enrollment::whereIn('class_id', $ids)
            ->whereIn('academic_year_id', array_values(array_unique(array_column($days, 'academic_year_id'))))
            ->where('starts_on', '<=', $last)->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $first))
            ->toBase()->get(['academic_year_id', 'status', 'starts_on', 'ends_on']);
        $groups = DailyAttendance::whereIn('class_id', $ids)->whereBetween('attendance_date', [$first, $last])->toBase()
            ->groupBy('attendance_date', 'status')->selectRaw('attendance_date, status, count(*) as n')->get();

        $rows = array_map(function (array $day) use ($enrolments, $groups) {
            $counts = array_fill_keys(DailyAttendance::STATUSES, 0);
            foreach ($groups->where('attendance_date', $day['date']) as $g) {
                $counts[$g->status] += (int) $g->n;
            }
            $students = $enrolments->filter(fn ($e) => (int) $e->academic_year_id === $day['academic_year_id'] && AttendanceRoster::covers($e, $day['date']))->count();

            return self::row(null, $day['date'], null, $students, $counts) + ['date' => $day['date']];
        }, $days);

        return ['rows' => $rows, 'totals' => self::totals($rows)];
    }

    /**
     * @param  array<string, int>  $counts  by status
     * @return array<string, mixed>
     */
    private static function row(?int $classId, string $name, ?string $section, int $students, array $counts): array
    {
        $recorded = array_sum($counts);

        return ['class_id' => $classId, 'name' => $name, 'section' => $section, 'students' => $students] + $counts + [
            'not_recorded' => max(0, $students - $recorded),
            'pct_present' => $students > 0 ? (int) round($counts['present'] * 100 / $students) : null,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private static function totals(array $rows): array
    {
        $sum = fn (string $key) => (int) array_sum(array_column($rows, $key));
        $students = $sum('students');

        return ['students' => $students, 'present' => $sum('present'), 'absent' => $sum('absent'), 'late' => $sum('late'), 'excused' => $sum('excused'),
            'not_recorded' => $sum('not_recorded'), 'pct_present' => $students > 0 ? (int) round($sum('present') * 100 / $students) : null, 'rows' => count($rows)];
    }
}
