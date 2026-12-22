<?php

namespace App\Modules\Attendance\Actions;

use App\Models\User;
use App\Modules\Attendance\Models\DailyAttendance;
use App\Modules\Attendance\Models\DailyAttendanceTrash;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Services\AuditService;
use Illuminate\Support\Facades\DB;

class ClearRegisterAction extends RegisterWriteAction
{
    /**
     * Clears the register of one class on any day, or one student's row. The cleared rows are archived in the same transaction
     * (90 days, restorable), so a failed archive means nothing is cleared. The audit keeps counts only.
     *
     * @param  array<string, mixed>  $data  class_id, date, student_id (optional)
     * @return array{cleared: int}
     */
    public function execute(array $data, User $actor): array
    {
        $class = SchoolClass::with('yearGroup.section')->findOrFail((int) $data['class_id']);
        $date = (string) $data['date'];

        return DB::transaction(function () use ($actor, $class, $date, $data): array {
            $term = $this->prepare($actor, $class, $date, 'clear');

            $rows = DailyAttendance::where('class_id', $class->id)->where('attendance_date', $date)
                ->when(isset($data['student_id']), fn ($q) => $q->where('student_id', (int) $data['student_id']))
                ->orderBy('id')->lockForUpdate()->get();
            if ($rows->isNotEmpty()) {
                $trash = DailyAttendanceTrash::create([
                    'class_id' => $class->id, 'attendance_date' => $date, 'term_id' => $term->id, 'cleared_by' => $actor->id,
                    'cleared_at' => now(), 'purge_after' => now()->addDays(DailyAttendanceTrash::KEEP_DAYS),
                    'payload' => $rows->map->only(['student_id', 'status', 'note', 'recorded_by', 'version'])->values()->all(),
                ]);
                DailyAttendance::whereIn('id', $rows->pluck('id'))->delete();
                AuditService::log($actor, 'attendance.cleared', DailyAttendance::class, "{$class->id}:{$date}",
                    ['counts' => $rows->pluck('status')->countBy()->all()], ['cleared' => $rows->count(), 'trash_id' => $trash->id]);
            }

            return ['cleared' => $rows->count()];
        }, 3);
    }
}
