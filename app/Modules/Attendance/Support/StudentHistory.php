<?php

namespace App\Modules\Attendance\Support;

use App\Models\User;
use App\Modules\Attendance\Models\DailyAttendance;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\Student;
use Illuminate\Support\Carbon;

/** One student's attendance, newest first, only in classes the viewer may open. Capped and paged; reads write nothing and log nothing. */
final class StudentHistory
{
    /** May this viewer open this student's history? Only if the student is on, or was recorded in, a class the viewer may see. */
    public static function canView(User $user, Student $student): bool
    {
        $ids = self::classIds($user);

        return $ids !== [] && (DailyAttendance::where('student_id', $student->id)->whereIn('class_id', $ids)->exists()
            || Enrollment::where('student_id', $student->id)->whereIn('class_id', $ids)->exists());
    }

    /** @return array<string, mixed> */
    public function page(User $user, Student $student, int $page): array
    {
        $ids = self::classIds($user);
        $size = (int) config('attendance.history_page_size');
        $cap = (int) config('attendance.history_cap');
        $offset = ($page - 1) * $size;
        $limit = max(0, min($size, $cap - $offset));

        $query = fn () => DailyAttendance::where('student_id', $student->id)->whereIn('class_id', $ids);
        $rows = $limit === 0 ? collect() : $query()->with(['recorder:id,name', 'schoolClass.yearGroup'])->orderByDesc('attendance_date')->orderByDesc('id')->offset($offset)->limit($limit + 1)->get();
        $counts = $query()->toBase()->groupBy('status')->selectRaw('status, count(*) as n')->pluck('n', 'status');
        $total = (int) $counts->sum();
        $more = $rows->count() > $limit && $offset + $limit < $cap;

        return [
            'student' => ['id' => $student->id, 'name' => $student->full_name, 'admission_number' => $student->admission_number],
            'summary' => collect(DailyAttendance::STATUSES)->mapWithKeys(fn ($s) => [$s => (int) ($counts[$s] ?? 0)])->all() + ['total' => $total],
            'rows' => $rows->take($limit)->map(fn (DailyAttendance $r) => [
                'date' => Carbon::parse($r->attendance_date)->toDateString(), 'status' => $r->status, 'note' => $r->note, 'class_name' => $r->schoolClass->display_name,
                'recorded_by' => $r->recorder?->name, 'updated_at' => $r->updated_at?->toIso8601String(),
            ])->values()->all(),
            'page' => $page, 'has_more' => $more, 'capped' => $total > $cap,
        ];
    }

    /** @return list<int> */
    private static function classIds(User $user): array
    {
        return (new AttendanceAccess($user))->classes()->pluck('id')->map(fn ($id) => (int) $id)->all();
    }
}
