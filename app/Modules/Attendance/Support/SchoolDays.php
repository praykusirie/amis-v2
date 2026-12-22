<?php

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Models\SchoolClosure;
use App\Modules\Core\Models\Term;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

/**
 * The list of school days in a range: a weekday, inside a term, not inside a closure. Two queries however long the range is.
 * Same rule as SchoolCalendar::term and ::offReason for one date; keep them in step.
 */
final class SchoolDays
{
    /** @return list<array{date: string, term_id: int, academic_year_id: int}> oldest first */
    public static function between(string $from, string $to): array
    {
        if ($from > $to) {
            return [];
        }
        $terms = Term::whereDate('start_date', '<=', $to)->whereDate('end_date', '>=', $from)->orderBy('start_date')->get(['id', 'academic_year_id', 'start_date', 'end_date']);
        $closures = SchoolClosure::whereDate('start_date', '<=', $to)->whereDate('end_date', '>=', $from)->get(['start_date', 'end_date']);

        $days = [];
        for ($d = CarbonImmutable::parse($from); $d->toDateString() <= $to; $d = $d->addDay()) {
            $date = $d->toDateString();
            if ($d->isWeekend()) {
                continue;
            }
            $term = $terms->first(fn (Term $t) => Carbon::parse($t->start_date)->toDateString() <= $date && Carbon::parse($t->end_date)->toDateString() >= $date);
            if ($term === null) {
                continue;
            }
            if ($closures->contains(fn (SchoolClosure $c) => Carbon::parse($c->start_date)->toDateString() <= $date && Carbon::parse($c->end_date)->toDateString() >= $date)) {
                continue;
            }
            $days[] = ['date' => $date, 'term_id' => $term->id, 'academic_year_id' => $term->academic_year_id];
        }

        return $days;
    }

    /** @return list<array{date: string, term_id: int, academic_year_id: int}> the latest $count school days up to and including $end, oldest first */
    public static function latest(string $end, int $count): array
    {
        $from = CarbonImmutable::parse($end)->subDays((int) config('attendance.school_day_lookback_days'))->toDateString();

        return array_slice(self::between($from, $end), -$count);
    }
}
