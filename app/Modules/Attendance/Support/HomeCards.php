<?php

namespace App\Modules\Attendance\Support;

use App\Models\User;
use App\Modules\Core\Models\ClassStaff;

/** The attendance cards on the role home page: one metric, one sentence, one next action each (amis-ui-standards section 4). */
class HomeCards
{
    public function __construct(private AttendanceSnapshot $snapshot, private AttendanceAlerts $alerts) {}

    /** @return list<array{key: string, label: string, value: string, hint: string, href: string, action: string}> */
    public function for(User $user): array
    {
        if (! $user->is_active || ! $user->can('attendance.daily.view')) {
            return [];
        }
        $access = new AttendanceAccess($user);
        $classes = $access->classes();
        $cards = [];

        $mine = ClassStaff::where('user_id', $user->id)->pluck('class_id')->all();
        if ($mine !== []) {
            $day = $this->snapshot->day($classes->whereIn('id', $mine)->values(), SchoolCalendar::today());
            $todo = collect($day['rows'])->filter(fn ($r) => $r['students'] > 0 && $r['not_recorded'] > 0);
            $cards[] = ['key' => 'to_record', 'label' => 'Attendance to record today', 'value' => (string) $todo->count(),
                'hint' => $day['state'] !== 'ready' ? 'There is no register today.' : ($todo->isEmpty() ? 'Your registers are done for today.' : 'Open the register for '.$todo->first()['name'].($todo->count() > 1 ? ' and '.($todo->count() - 1).' more' : '').'.'),
                'href' => '/attendance/register', 'action' => 'Open register'];
        }

        if ($user->hasRole(['head_of_primary', 'head_of_secondary', 'deputy_lower_secondary', 'deputy_upper_secondary'])) {
            $unrecorded = $this->alerts->unrecorded($classes);
            $cards[] = ['key' => 'unrecorded', 'label' => 'Unrecorded classes', 'value' => (string) $unrecorded['total'],
                'hint' => $unrecorded['total'] === 0 ? 'Every class has attendance for the school days so far.' : 'Classes with no attendance on a school day this term.',
                'href' => '/attendance/dashboard', 'action' => 'See the alerts'];
        }

        if ($user->hasRole(AttendanceAccess::VIEW_ALL_ROLES)) {
            $day = $this->snapshot->day($classes, SchoolCalendar::today());
            $t = $day['totals'];
            $cards[] = ['key' => 'snapshot', 'label' => 'Today\'s attendance', 'value' => $t['pct_present'] === null ? '—' : $t['pct_present'].'%',
                'hint' => $day['state'] !== 'ready' ? ($day['message'] ?? 'There is no register today.') : $t['present'].' of '.$t['students'].' students present; '.$t['not_recorded'].' not recorded yet.',
                'href' => '/attendance/dashboard', 'action' => 'Open the dashboard'];
        }

        return $cards;
    }
}
