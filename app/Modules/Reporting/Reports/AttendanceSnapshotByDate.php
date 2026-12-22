<?php

namespace App\Modules\Reporting\Reports;

use App\Modules\Attendance\Support\AttendanceSnapshot;
use App\Modules\Attendance\Support\SchoolCalendar;
use App\Modules\Reporting\Contracts\ReportSource;
use App\Modules\Reporting\Support\Column;
use App\Modules\Reporting\Support\ComputedSource;
use App\Modules\Reporting\Support\ReportContext;
use App\Modules\Reporting\Support\ReportSpec;
use App\Modules\Reporting\Support\Sort;

/** Every class this person may open on one day: the dashboard's day table, as a file. Same counts, same code. */
class AttendanceSnapshotByDate extends AttendanceReport
{
    public function key(): string
    {
        return 'attendance-snapshot';
    }

    public function title(): string
    {
        return 'Attendance snapshot for a day';
    }

    public function description(): string
    {
        return 'Students, present, absent, late, excused and not recorded for each class on one day.';
    }

    public function filters(ReportContext $c): array
    {
        return [$this->dateFilter('date', 'Date', SchoolCalendar::today())];
    }

    public function columns(ReportContext $c, array $filters): array
    {
        return [
            new Column('class', 'Class', 'text', true, true),
            new Column('section', 'Section', 'text', true, true),
            new Column('students', 'Students', 'number', true, true),
            new Column('present', 'Present', 'number', true, true),
            new Column('absent', 'Absent', 'number', true, true),
            new Column('late', 'Late', 'number', true, true),
            new Column('excused', 'Excused', 'number', true, true),
            new Column('not_recorded', 'Not recorded', 'number', true, true),
            new Column('pct_present', '% present', 'number', true, true),
            new Column('recorded_by', 'Recorded by', 'text', false),
            new Column('updated_at', 'Updated at', 'text', false),
        ];
    }

    public function defaultSort(): Sort
    {
        return new Sort('class');
    }

    public function source(ReportContext $c, ReportSpec $spec): ReportSource
    {
        $meta = ['source' => null, 'problem' => null, 'notes' => ['% present is present students out of everyone on the class list. Late and excused are not counted as present.']];
        if (! isset($spec->filters['date'])) {
            return new ComputedSource([], $spec->sort, $spec->dir, ['problem' => 'Choose a date to see this report.'] + $meta);
        }

        $day = (new AttendanceSnapshot)->day($this->access($c)->classes(), $spec->filters['date']);
        if ($day['state'] !== 'ready') {
            return new ComputedSource([], $spec->sort, $spec->dir, ['problem' => $day['message']] + $meta);
        }
        $rows = array_map(fn (array $r) => [
            'class' => $r['name'], 'section' => $r['section'], 'students' => $r['students'], 'present' => $r['present'], 'absent' => $r['absent'],
            'late' => $r['late'], 'excused' => $r['excused'], 'not_recorded' => $r['not_recorded'], 'pct_present' => $r['pct_present'],
            'recorded_by' => $r['recorded_by'], 'updated_at' => $r['updated_at'],
        ], $day['rows']);

        return new ComputedSource($rows, $spec->sort, $spec->dir, $meta);
    }
}
