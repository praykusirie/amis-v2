<?php

namespace App\Modules\Attendance\Support;

use App\Models\User;
use App\Modules\Attendance\Models\DailyAttendance;
use App\Modules\Attendance\Models\DailyAttendanceTrash;
use App\Modules\Core\Models\SchoolClass;
use Illuminate\Support\Carbon;

/** What the register page shows for one class and day. Reads only: opening a register never writes a row. */
class RegisterPage
{
    /** @return array<string, mixed> */
    public function build(User $user, ?int $classId, ?string $date): array
    {
        $access = new AttendanceAccess($user);
        $today = SchoolCalendar::today();
        $date ??= $today;
        $classes = $access->classes();
        $class = $classes->firstWhere('id', $classId) ?? ($classId === null ? $classes->first() : null);

        $props = [
            'today' => $today,
            'date' => $date,
            'classes' => $classes->map(fn (SchoolClass $c) => ['id' => $c->id, 'name' => $c->display_name, 'section' => $c->yearGroup->section->name])->all(),
            'class_id' => $class?->id,
            'state' => 'ready',
            'message' => null,
            'term' => null,
            'rows' => [],
            'can' => ['record' => false, 'correct' => false, 'restore' => false],
            'trash' => [],
            'locked' => false,
        ];
        if ($class === null) {
            return ['state' => 'no_class', 'message' => $classId !== null ? 'You may not open that class.' : 'There is no class for you to see. Class staff, heads, deputies and reception see classes here.'] + $props;
        }
        if ($date > $today) {
            return ['state' => 'future', 'message' => 'That day has not happened yet.'] + $props;
        }
        $term = SchoolCalendar::term($date);
        if ($term === null) {
            return ['state' => 'no_term', 'message' => 'No open term for this date.'] + $props;
        }
        $off = SchoolCalendar::offReason($date);
        if ($off !== null) {
            return ['state' => 'non_school', 'message' => $off === 'weekend' ? 'This day is a '.Carbon::parse($date)->format('l').'. There is no register.' : 'The school is closed this day. There is no register.', 'term' => ['id' => $term->id, 'name' => $term->name]] + $props;
        }

        $locked = TermGate::lockedMessage($term, $class) !== null;
        $record = $access->canRecord($class) && ! $locked;
        $stored = DailyAttendance::with('recorder:id,name')->where('class_id', $class->id)->where('attendance_date', $date)->get()->keyBy('student_id');
        $students = AttendanceRoster::students($class, $term, $date);

        $props['term'] = ['id' => $term->id, 'name' => $term->name];
        $props['locked'] = $locked;
        $props['can'] = ['record' => $record, 'correct' => $record && $access->canCorrectPast(), 'restore' => $record && $user->can('trash.restore')];
        $props['trash'] = $access->canRecord($class) ? $this->trash($class) : [];
        $props['rows'] = $students->map(function ($s) use ($stored) {
            $row = $stored->get($s->id);

            return [
                'student_id' => $s->id, 'name' => $s->full_name, 'admission_number' => $s->admission_number,
                'status' => $row?->status, 'note' => $row?->note, 'version' => $row->version ?? 0,
                'recorded_by' => $row?->recorder?->name, 'updated_at' => $row?->updated_at?->toIso8601String(),
            ];
        })->all();
        if ($props['rows'] === []) {
            $props['state'] = 'no_students';
            $props['message'] = 'No students were on this class list on that day.';
        }

        return $props;
    }

    /**
     * Cleared registers of this class still inside their 90 days. One query for the entries, the clearer's name from one eager load.
     *
     * @return list<array<string, mixed>>
     */
    private function trash(SchoolClass $class): array
    {
        return DailyAttendanceTrash::with('clearedBy:id,name')->where('class_id', $class->id)->whereNull('restored_at')
            ->where('purge_after', '>', now())->orderByDesc('cleared_at')->limit(50)->get()
            ->map(fn (DailyAttendanceTrash $t) => [
                'id' => $t->id, 'date' => $t->attendance_date->toDateString(), 'cleared_by' => $t->clearedBy?->name,
                'cleared_at' => $t->cleared_at->toIso8601String(), 'days_left' => (int) ceil(now()->diffInDays($t->purge_after, false)),
                'counts' => collect($t->payload)->pluck('status')->countBy()->all(),
            ])->all();
    }
}
