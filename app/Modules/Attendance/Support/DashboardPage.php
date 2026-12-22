<?php

namespace App\Modules\Attendance\Support;

use App\Models\User;
use Carbon\CarbonImmutable;

/** What the attendance dashboard shows. The view and date come from the URL; the numbers are only for classes this person may open. */
class DashboardPage
{
    public const VIEWS = ['day', 'week', 'month'];

    public function __construct(private AttendanceSnapshot $snapshot, private AttendanceAlerts $alerts) {}

    /** @return array{from: string, to: string, label: string} the period a date falls in, for each view */
    public static function period(string $view, string $date): array
    {
        $d = CarbonImmutable::parse($date);
        [$from, $to] = match ($view) {
            'week' => [$d->startOfWeek(), $d->endOfWeek()],
            'month' => [$d->startOfMonth(), $d->endOfMonth()],
            default => [$d, $d],
        };
        $label = match ($view) {
            'week' => $from->format('j M').' to '.$to->format('j M Y'),
            'month' => $from->format('F Y'),
            default => $d->format('l j F Y'),
        };

        return ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'label' => $label];
    }

    /** @return array<string, mixed> */
    public function snapshot(User $user, string $view, string $date): array
    {
        $classes = (new AttendanceAccess($user))->classes();
        $period = self::period($view, $date);

        return $view === 'day'
            ? $this->snapshot->day($classes, $date) + ['view' => 'day']
            : ['view' => $view, 'state' => 'ready', 'message' => null] + $this->snapshot->range($classes, $period['from'], $period['to']);
    }

    /** @return array<string, mixed> */
    public function alerts(User $user): array
    {
        $classes = (new AttendanceAccess($user))->classes();

        return ['unrecorded' => $this->alerts->unrecorded($classes), 'absences' => $this->alerts->consecutiveAbsences($classes)];
    }
}
