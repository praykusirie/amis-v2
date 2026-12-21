<?php

namespace App\Modules\Attendance\Actions;

use App\Models\User;
use App\Modules\Attendance\Models\DailyAttendance;
use App\Modules\Attendance\Support\SchoolCalendar;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Services\AuditService;
use Illuminate\Support\Facades\DB;

class ClearRegisterAction extends RegisterWriteAction
{
    /**
     * Clears today's register of one class, or one student's row. Earlier days are never cleared, by anyone: an administrator corrects them.
     * There is no restore until the recycle bin exists (Phase 12); the audit keeps the counts only.
     *
     * @param  array<string, mixed>  $data  class_id, date, student_id (optional)
     * @return array{cleared: int}
     */
    public function execute(array $data, User $actor): array
    {
        $class = SchoolClass::with('yearGroup.section')->findOrFail((int) $data['class_id']);
        $date = (string) $data['date'];

        return DB::transaction(function () use ($actor, $class, $date, $data): array {
            $this->prepare($actor, $class, $date, 'clear');
            if ($date !== SchoolCalendar::today()) {
                $this->refuse('date', 'Only today\'s register can be cleared. Ask an administrator to correct an earlier day.');
            }

            $rows = DailyAttendance::where('class_id', $class->id)->where('attendance_date', $date)
                ->when(isset($data['student_id']), fn ($q) => $q->where('student_id', (int) $data['student_id']))
                ->orderBy('id')->lockForUpdate()->get();
            if ($rows->isNotEmpty()) {
                DailyAttendance::whereIn('id', $rows->pluck('id'))->delete();
                AuditService::log($actor, 'attendance.cleared', DailyAttendance::class, "{$class->id}:{$date}",
                    ['counts' => $rows->pluck('status')->countBy()->all()], ['cleared' => $rows->count()]);
            }

            return ['cleared' => $rows->count()];
        }, 3);
    }
}
