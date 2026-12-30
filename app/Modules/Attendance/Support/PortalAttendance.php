<?php

namespace App\Modules\Attendance\Support;

use App\Models\User;
use App\Modules\Identity\Support\OwnChildren;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * What a guardian may read of the daily register: date and status of their OWN child, nothing else. The column list is explicit,
 * so the staff note and the name of whoever recorded the row can never reach a parent page. Refuses (404) any pupil that is not the guardian's.
 */
final class PortalAttendance
{
    public const PAGE_SIZE = 30;

    public const MAX_PAGE = 50;

    /**
     * The terms in which this child has register rows, newest first. A term without rows is not offered.
     *
     * @return list<array{id: int, label: string}>
     */
    public function terms(User $guardian, int $studentId): array
    {
        $this->own($guardian, $studentId);

        return DB::table('daily_attendance as a')
            ->join('terms as t', 't.id', '=', 'a.term_id')->join('academic_years as y', 'y.id', '=', 't.academic_year_id')
            ->where('a.student_id', $studentId)->groupBy('t.id', 't.name', 'y.year_label')->orderByDesc('t.id')
            ->get(['t.id', 't.name', 'y.year_label'])
            ->map(fn ($r) => ['id' => (int) $r->id, 'label' => "{$r->year_label} - {$r->name}"])->all();
    }

    /**
     * Totals of one term and one page of recent days. Late counts as present; excused is shown apart. `rate` is null when nothing is recorded.
     *
     * @return array{summary: array{present: int, late: int, absent: int, excused: int, total: int, rate: int|null}, days: list<array{date: string, status: string}>, more: bool}
     */
    public function term(User $guardian, int $studentId, int $termId, int $page): array
    {
        $this->own($guardian, $studentId);
        $page = max(1, min($page, self::MAX_PAGE));

        $counts = DB::table('daily_attendance')->where('student_id', $studentId)->where('term_id', $termId)
            ->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $rows = DB::table('daily_attendance')->where('student_id', $studentId)->where('term_id', $termId)
            ->orderByDesc('attendance_date')->offset(($page - 1) * self::PAGE_SIZE)->limit(self::PAGE_SIZE + 1)
            ->get(['attendance_date', 'status']);

        [$present, $late, $absent, $excused] = [(int) ($counts['present'] ?? 0), (int) ($counts['late'] ?? 0), (int) ($counts['absent'] ?? 0), (int) ($counts['excused'] ?? 0)];
        $total = $present + $late + $absent + $excused;

        return [
            'summary' => ['present' => $present, 'late' => $late, 'absent' => $absent, 'excused' => $excused, 'total' => $total,
                'rate' => $total === 0 ? null : (int) round(($present + $late) / $total * 100)],
            'days' => $rows->take(self::PAGE_SIZE)->map(fn ($r) => [
                'date' => Carbon::parse($r->attendance_date, 'Africa/Dar_es_Salaam')->format('D j M Y'), 'status' => $r->status,
            ])->values()->all(),
            'more' => $rows->count() > self::PAGE_SIZE && $page < self::MAX_PAGE,
        ];
    }

    private function own(User $guardian, int $studentId): void
    {
        abort_unless($guardian->is_active && OwnChildren::forUser($guardian)->has($studentId), 404);
    }
}
