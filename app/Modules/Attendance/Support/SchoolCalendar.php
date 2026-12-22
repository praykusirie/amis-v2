<?php

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Models\SchoolClosure;
use App\Modules\Core\Models\Term;
use Illuminate\Support\Carbon;

/** School time (Africa/Dar_es_Salaam), the term a date falls in, and whether school is on. The app clock is UTC, so nothing else may say "today". */
final class SchoolCalendar
{
    public const TIMEZONE = 'Africa/Dar_es_Salaam';

    public static function today(): string
    {
        return now(self::TIMEZONE)->toDateString();
    }

    public static function term(string $date): ?Term
    {
        return Term::whereDate('start_date', '<=', $date)->whereDate('end_date', '>=', $date)->orderBy('start_date')->first();
    }

    /** 'weekend' or 'closure' when school is off that day, else null. */
    public static function offReason(string $date): ?string
    {
        if (Carbon::parse($date)->isWeekend()) {
            return 'weekend';
        }

        return SchoolClosure::whereDate('start_date', '<=', $date)->whereDate('end_date', '>=', $date)->exists() ? 'closure' : null;
    }
}
