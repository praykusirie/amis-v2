<?php

namespace App\Modules\Reporting\Support;

/** The menu groups. Finance, admissions and audit groups arrive with their modules. */
enum ReportGroup: string
{
    case Results = 'results';
    case Attendance = 'attendance';
    case Students = 'students';
    case Teaching = 'teaching';

    public function label(): string
    {
        return match ($this) {
            self::Results => 'Results reports',
            self::Attendance => 'Attendance reports',
            self::Students => 'Students and classes',
            self::Teaching => 'Teaching and staff',
        };
    }
}
