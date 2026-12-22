<?php

namespace App\Modules\Reporting\Reports;

use App\Modules\Attendance\Models\DailyAttendance;
use App\Modules\Attendance\Support\StudentHistory;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use App\Modules\Reporting\Contracts\ReportSource;
use App\Modules\Reporting\Support\Column;
use App\Modules\Reporting\Support\ComputedSource;
use App\Modules\Reporting\Support\Filter;
use App\Modules\Reporting\Support\QuerySource;
use App\Modules\Reporting\Support\ReportContext;
use App\Modules\Reporting\Support\ReportSpec;
use App\Modules\Reporting\Support\Sort;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/** One student's recorded days, only in classes the person may open (the same rule as the history sheet). The class filter only helps to find the student. */
class StudentAttendanceHistory extends AttendanceReport
{
    public function key(): string
    {
        return 'attendance-history';
    }

    public function title(): string
    {
        return 'Student attendance history';
    }

    public function description(): string
    {
        return 'Every recorded day for one student, newest first. Choose the class to find the student.';
    }

    public function filters(ReportContext $c): array
    {
        return [
            new Filter('class_id', 'Class', 'id', $this->classOptions($c), null, true),
            new Filter('student_id', 'Student', 'id', $this->studentOptions($c), null, true),
            $this->dateFilter('from', 'From', null, false),
            $this->dateFilter('to', 'To', null, false),
        ];
    }

    public function columns(ReportContext $c, array $filters): array
    {
        return [
            new Column('date', 'Date', 'date', true, true),
            new Column('status', 'Status', 'text', true, true),
            new Column('class', 'Class', 'text', true, true),
            new Column('note', 'Note', 'text', false, false, 'personal'),
            new Column('recorded_by', 'Recorded by', 'text', false),
        ];
    }

    public function defaultSort(): Sort
    {
        return new Sort('date', 'desc');
    }

    public function authorize(ReportContext $c, array $filters): void
    {
        parent::authorize($c, $filters);
        if (isset($filters['student_id']) && ! StudentHistory::canView($c->user, Student::findOrFail((int) $filters['student_id']))) {
            throw new AuthorizationException('That student is outside your access.');
        }
    }

    public function source(ReportContext $c, ReportSpec $spec): ReportSource
    {
        $f = $spec->filters;
        $meta = ['source' => null, 'problem' => null, 'notes' => ['Only classes you may open are included.']];
        if (! isset($f['student_id'])) {
            return new ComputedSource([], $spec->sort, $spec->dir, ['problem' => 'Choose a class and a student to see this report.'] + $meta);
        }
        if (isset($f['from'], $f['to']) && $f['from'] > $f['to']) {
            return new ComputedSource([], $spec->sort, $spec->dir, ['problem' => 'The first day cannot be after the last day.'] + $meta);
        }

        $query = DailyAttendance::query()
            ->select(['daily_attendance.id', 'daily_attendance.attendance_date', 'daily_attendance.status', 'daily_attendance.note', 'daily_attendance.class_id', 'users.name as recorder_name'])
            ->leftJoin('users', 'users.id', '=', 'daily_attendance.recorded_by')
            ->where('daily_attendance.student_id', (int) $f['student_id'])
            ->whereIn('daily_attendance.class_id', $this->access($c)->classes()->pluck('id'))
            ->when(isset($f['from']), fn ($q) => $q->where('daily_attendance.attendance_date', '>=', $f['from']))
            ->when(isset($f['to']), fn ($q) => $q->where('daily_attendance.attendance_date', '<=', $f['to']));

        return new QuerySource(
            $query,
            function (Collection $rows) {
                $names = SchoolClass::with('yearGroup')->whereIn('id', $rows->pluck('class_id')->unique()->values())->get()->keyBy('id');

                return $rows->map(fn (DailyAttendance $r) => [
                    'date' => Carbon::parse($r->attendance_date)->toDateString(),
                    'status' => ucfirst($r->status),
                    'class' => $names->get($r->class_id)?->display_name,
                    'note' => $r->note,
                    'recorded_by' => $r->getAttribute('recorder_name'),
                ])->all();
            },
            [
                'date' => ['daily_attendance.attendance_date'],
                'status' => ['daily_attendance.status', 'daily_attendance.attendance_date'],
                'class' => ['daily_attendance.class_id', 'daily_attendance.attendance_date'],
            ],
            $spec->sort,
            $spec->dir,
            'daily_attendance.id',
            $meta,
        );
    }

    /**
     * The students on the lists of the classes this person may open, each tied to its class so the page offers only the chosen class's students.
     * Current academic year only; an older year's student is reached by exporting from that year's class.
     *
     * @return list<array{value: string, label: string, classes: list<string>}>
     */
    private function studentOptions(ReportContext $c): array
    {
        return $c->memo('attendance-history-students', function () use ($c) {
            $classIds = $this->access($c)->classes()->pluck('id');
            $year = $c->currentYearId();
            $rows = Enrollment::query()->join('students', 'students.id', '=', 'student_enrollments.student_id')
                ->whereIn('student_enrollments.class_id', $classIds)->where('student_enrollments.academic_year_id', $year)
                ->orderBy('students.last_name')->orderBy('students.first_name')
                ->toBase()->get(['student_enrollments.student_id', 'student_enrollments.class_id', 'students.first_name', 'students.last_name', 'students.admission_number']);

            return $rows->groupBy('student_id')->map(fn ($g) => [
                'value' => (string) $g->first()->student_id,
                'label' => $g->first()->last_name.', '.$g->first()->first_name.' ('.$g->first()->admission_number.')',
                'classes' => $g->pluck('class_id')->map(fn ($id) => (string) $id)->unique()->values()->all(),
            ])->values()->all();
        });
    }
}
