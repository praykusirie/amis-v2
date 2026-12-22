<?php

namespace App\Modules\Attendance\Actions;

use App\Models\User;
use App\Modules\Attendance\Models\DailyAttendance;
use App\Modules\Attendance\Models\DailyAttendanceTrash;
use App\Modules\Attendance\Support\AttendanceRoster;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Services\AuditService;
use Illuminate\Support\Facades\DB;

class RestoreRegisterAction extends RegisterWriteAction
{
    /**
     * Brings a cleared register back. Needs trash.restore AND the right to record that class. Refused, saying why, when the entry was
     * already restored or has expired, any of its pupils now has a row that day, the pupil is no longer on the class list that day,
     * or the term is locked. Nothing is partly restored.
     *
     * @return array{restored: int}
     */
    public function execute(DailyAttendanceTrash $entry, User $actor): array
    {
        $class = SchoolClass::with('yearGroup.section')->findOrFail($entry->class_id);

        return DB::transaction(function () use ($entry, $actor, $class): array {
            $locked = DailyAttendanceTrash::whereKey($entry->id)->lockForUpdate()->firstOrFail();
            $date = $locked->attendance_date->toDateString();
            $term = $this->prepare($actor, $class, $date, 'restore');

            if ($locked->restored_at !== null) {
                $this->refuse('trash', 'This register was already restored.');
            }
            if ($locked->purge_after->isPast()) {
                $this->refuse('trash', 'This register was kept for 90 days and has expired.');
            }

            $ids = array_map(fn (array $r) => (int) $r['student_id'], $locked->payload);
            if (DailyAttendance::where('attendance_date', $date)->whereIn('student_id', $ids)->lockForUpdate()->exists()) {
                $this->refuse('trash', 'Attendance has been recorded again for this day. Restoring would overwrite it.');
            }
            $roster = AttendanceRoster::students($class, $term, $date)->pluck('id')->flip();
            if (collect($ids)->contains(fn (int $id) => ! $roster->has($id))) {
                $this->refuse('trash', 'A pupil in this register is no longer on the class list for that day.');
            }

            foreach ($locked->payload as $r) {
                DailyAttendance::create([
                    'class_id' => $class->id, 'student_id' => (int) $r['student_id'], 'term_id' => $term->id, 'attendance_date' => $date,
                    'status' => $r['status'], 'note' => $r['note'], 'recorded_by' => $r['recorded_by'], 'version' => 1,
                ]);
            }
            $locked->update(['restored_at' => now(), 'restored_by' => $actor->id]);
            AuditService::log($actor, 'attendance.restored', DailyAttendance::class, "{$class->id}:{$date}", null,
                ['counts' => collect($locked->payload)->pluck('status')->countBy()->all(), 'restored' => count($ids), 'trash_id' => $locked->id]);

            return ['restored' => count($ids)];
        }, 3);
    }
}
