<?php

namespace App\Modules\Attendance\Actions;

use App\Models\User;
use App\Modules\Attendance\Models\DailyAttendance;
use App\Modules\Attendance\Support\AttendanceRoster;
use App\Modules\Attendance\Support\RegisterConflict;
use App\Modules\Attendance\Support\SchoolCalendar;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Services\AuditService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class SaveRegisterAction extends RegisterWriteAction
{
    /**
     * Saves a class register for one day, all or nothing. Every row is checked first; one problem saves nothing.
     * Today: class staff and admins record and change freely. An earlier day: a student with no record yet may be backfilled;
     * changing a recorded row needs an admin and a reason of 10 or more characters. A row's version must match the stored one.
     *
     * @param  array<string, mixed>  $data  class_id, date, rows[student_id, status, note, version], reason
     * @return array{rows: list<array<string, mixed>>, saved: int}
     */
    public function execute(array $data, User $actor): array
    {
        $class = SchoolClass::with('yearGroup.section')->findOrFail((int) $data['class_id']);
        $date = (string) $data['date'];
        /** @var list<array<string, mixed>> $rows */
        $rows = array_values($data['rows']);

        return DB::transaction(function () use ($actor, $class, $date, $rows, $data): array {
            $term = $this->prepare($actor, $class, $date, 'record');

            $roster = AttendanceRoster::students($class, $term, $date)->pluck('id')->flip();
            $sent = [];
            foreach ($rows as $row) {
                $id = (int) $row['student_id'];
                if (isset($sent[$id])) {
                    $this->refuse('rows', 'The same student was sent twice. Nothing was saved.');
                }
                if (! $roster->has($id)) {
                    $this->refuse('rows', 'A student is not on this class list for that day. Nothing was saved.');
                }
                $sent[$id] = true;
            }

            $stored = DailyAttendance::where('attendance_date', $date)->whereIn('student_id', array_keys($sent))->orderBy('student_id')->lockForUpdate()->get()->keyBy('student_id');
            $before = $this->counts($class, $date);

            $creates = [];
            $updates = [];
            $conflicts = [];
            foreach ($rows as $row) {
                $current = $stored->get((int) $row['student_id']);
                $note = isset($row['note']) && $row['note'] !== '' ? (string) $row['note'] : null;
                if ($current === null) {
                    (int) $row['version'] === 0 ? $creates[] = [$row, $note] : $conflicts[] = (int) $row['student_id'];

                    continue;
                }
                if ((int) $current->class_id !== $class->id) {
                    $this->refuse('rows', 'A student was already recorded for this day by another class. Nothing was saved.');
                }
                if ($current->status === $row['status'] && $current->note === $note) {
                    continue;
                }
                (int) $row['version'] === $current->version ? $updates[] = [$current, $row, $note] : $conflicts[] = $current->student_id;
            }
            if ($conflicts !== []) {
                throw new RegisterConflict($this->present($conflicts, $date));
            }

            $isToday = $date === SchoolCalendar::today();
            if ($updates !== [] && ! $isToday) {
                if (! Gate::forUser(User::findOrFail($actor->id))->allows('correct', [DailyAttendance::class, $class])) {
                    $this->refuse('rows', 'A day that is already recorded can only be changed by an administrator.');
                }
                if (mb_strlen(trim((string) ($data['reason'] ?? ''))) < 10) {
                    $this->refuse('reason', 'Give a reason of at least 10 characters for changing an earlier day.');
                }
            }

            foreach ($creates as [$row, $note]) {
                try {
                    DailyAttendance::create([
                        'class_id' => $class->id, 'student_id' => (int) $row['student_id'], 'term_id' => $term->id, 'attendance_date' => $date,
                        'status' => $row['status'], 'note' => $note, 'recorded_by' => $actor->id, 'version' => 1,
                    ]);
                } catch (UniqueConstraintViolationException) {
                    throw new RegisterConflict($this->present([(int) $row['student_id']], $date));
                }
            }
            foreach ($updates as [$current, $row, $note]) {
                $done = DailyAttendance::whereKey($current->id)->where('version', $current->version)->update([
                    'status' => $row['status'], 'note' => $note, 'recorded_by' => $actor->id, 'version' => $current->version + 1, 'updated_at' => now(),
                ]);
                if ($done === 0) {
                    throw new RegisterConflict($this->present([$current->student_id], $date));
                }
            }

            $changed = count($creates) + count($updates);
            if ($changed > 0) {
                $kind = $isToday ? 'recorded' : ($updates !== [] ? 'corrected' : 'backfilled');
                AuditService::log($actor, "attendance.{$kind}", DailyAttendance::class, "{$class->id}:{$date}",
                    ['counts' => $before],
                    ['counts' => $this->counts($class, $date), 'created' => count($creates), 'updated' => count($updates), 'term_id' => $term->id]
                    + ($kind === 'corrected' ? ['reason' => trim((string) $data['reason'])] : []));
            }

            return ['rows' => $this->present(array_keys($sent), $date), 'saved' => $changed];
        }, 3);
    }

    /** @return array<string, int> number of rows per status for the class and day (counts only) */
    private function counts(SchoolClass $class, string $date): array
    {
        return DailyAttendance::where('class_id', $class->id)->where('attendance_date', $date)->pluck('status')->countBy()->all();
    }

    /**
     * @param  list<int>  $studentIds
     * @return list<array<string, mixed>>
     */
    private function present(array $studentIds, string $date): array
    {
        $stored = DailyAttendance::with('recorder:id,name')->where('attendance_date', $date)->whereIn('student_id', $studentIds)->get()->keyBy('student_id');

        return collect($studentIds)->map(fn (int $id) => ($row = $stored->get($id)) === null
            ? ['student_id' => $id, 'status' => null, 'note' => null, 'version' => 0, 'recorded_by' => null, 'updated_at' => null]
            : ['student_id' => $id, 'status' => $row->status, 'note' => $row->note, 'version' => $row->version, 'recorded_by' => $row->recorder?->name, 'updated_at' => $row->updated_at?->toIso8601String()])->values()->all();
    }
}
