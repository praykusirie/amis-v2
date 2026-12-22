<?php

namespace App\Modules\Reporting\Reports;

use App\Modules\Attendance\Models\DailyAttendance;
use App\Modules\Reporting\Contracts\ReportSource;
use App\Modules\Reporting\Support\Column;
use App\Modules\Reporting\Support\ComputedSource;
use App\Modules\Reporting\Support\Filter;
use App\Modules\Reporting\Support\QuerySource;
use App\Modules\Reporting\Support\ReportContext;
use App\Modules\Reporting\Support\ReportSpec;
use App\Modules\Reporting\Support\Sort;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/** One class's saved register over a date range: one row for each student and day recorded. */
class AttendanceRegisterRange extends AttendanceReport
{
    public function key(): string
    {
        return 'attendance-register';
    }

    public function title(): string
    {
        return 'Class register over a date range';
    }

    public function description(): string
    {
        return 'Each student\'s status for each day the register of one class was saved. Days with no record are not listed.';
    }

    public function filters(ReportContext $c): array
    {
        return [
            new Filter('class_id', 'Class', 'id', $this->classOptions($c), null, true),
            ...$this->rangeFilters(),
            $this->searchFilter('Student'),
        ];
    }

    public function columns(ReportContext $c, array $filters): array
    {
        return [
            new Column('date', 'Date', 'date', true, true),
            new Column('admission', 'Admission no', 'text', true, true),
            new Column('student', 'Student', 'text', true, true),
            new Column('status', 'Status', 'text', true, true),
            new Column('note', 'Note', 'text', false, false, 'personal'),
            new Column('recorded_by', 'Recorded by', 'text', false),
        ];
    }

    public function defaultSort(): Sort
    {
        return new Sort('date');
    }

    public function source(ReportContext $c, ReportSpec $spec): ReportSource
    {
        $f = $spec->filters;
        $meta = ['source' => null, 'problem' => null, 'notes' => ['Only days on which the register was saved are listed.']];
        if (! isset($f['class_id'], $f['from'], $f['to']) || $f['from'] > $f['to'] || ! $this->access($c)->canView($this->classOf((int) $f['class_id']))) {
            $why = isset($f['from'], $f['to']) && $f['from'] > $f['to'] ? 'The first day cannot be after the last day.' : 'Choose a class and a date range to see this report.';

            return new ComputedSource([], $spec->sort, $spec->dir, ['problem' => $why] + $meta);
        }

        $query = DailyAttendance::query()
            ->select(['daily_attendance.id', 'daily_attendance.attendance_date', 'daily_attendance.status', 'daily_attendance.note', 'students.admission_number', 'students.first_name', 'students.last_name', 'users.name as recorder_name'])
            ->join('students', 'students.id', '=', 'daily_attendance.student_id')
            ->leftJoin('users', 'users.id', '=', 'daily_attendance.recorded_by')
            ->where('daily_attendance.class_id', (int) $f['class_id'])
            ->whereBetween('daily_attendance.attendance_date', [$f['from'], $f['to']])
            ->when(isset($f['search']), function ($q) use ($f) {
                $like = '%'.$f['search'].'%';
                $q->where(fn ($w) => $w->where('students.first_name', 'like', $like)->orWhere('students.last_name', 'like', $like)->orWhere('students.admission_number', 'like', $like));
            });

        return new QuerySource(
            $query,
            fn (Collection $rows) => $rows->map(fn (DailyAttendance $r) => [
                'date' => Carbon::parse($r->attendance_date)->toDateString(),
                'admission' => $r->getAttribute('admission_number'),
                'student' => $r->getAttribute('last_name').', '.$r->getAttribute('first_name'),
                'status' => ucfirst($r->status),
                'note' => $r->note,
                'recorded_by' => $r->getAttribute('recorder_name'),
            ])->all(),
            [
                'date' => ['daily_attendance.attendance_date', 'students.last_name', 'students.first_name'],
                'admission' => ['students.admission_number'],
                'student' => ['students.last_name', 'students.first_name', 'daily_attendance.attendance_date'],
                'status' => ['daily_attendance.status', 'students.last_name', 'students.first_name'],
            ],
            $spec->sort,
            $spec->dir,
            'daily_attendance.id',
            $meta,
        );
    }
}
