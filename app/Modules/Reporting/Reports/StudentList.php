<?php

namespace App\Modules\Reporting\Reports;

use App\Modules\Core\Models\Enrollment;
use App\Modules\Reporting\Contracts\ReportSource;
use App\Modules\Reporting\Support\Column;
use App\Modules\Reporting\Support\Filter;
use App\Modules\Reporting\Support\FilterOptions;
use App\Modules\Reporting\Support\QuerySource;
use App\Modules\Reporting\Support\ReportContext;
use App\Modules\Reporting\Support\ReportGroup;
use App\Modules\Reporting\Support\ReportSpec;
use App\Modules\Reporting\Support\Sort;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;

/** (d) The students of one academic year, from that year's enrolments (so a student who has since moved or left still shows in the old class). */
class StudentList extends BaseReport
{
    /** The Students page already shows these roles every student; the report matches it. */
    private const SCHOOL_WIDE = ['admission_officer', 'accountant'];

    public function key(): string
    {
        return 'student-list';
    }

    public function group(): ReportGroup
    {
        return ReportGroup::Students;
    }

    public function title(): string
    {
        return 'Student list';
    }

    public function description(): string
    {
        return 'Students by class, section, gender and status for an academic year.';
    }

    public function ability(): string
    {
        return 'students.view';
    }

    public function filters(ReportContext $c): array
    {
        return [
            $this->yearFilter($c),
            new Filter('section_id', 'Section', 'select', FilterOptions::sections()),
            new Filter('class_id', 'Class', 'id', FilterOptions::classes($c->scope(null, self::SCHOOL_WIDE))),
            new Filter('gender', 'Gender', 'select', [['value' => 'M', 'label' => 'Male'], ['value' => 'F', 'label' => 'Female']]),
            new Filter('status', 'Status', 'select', [['value' => 'active', 'label' => 'Active'], ['value' => 'left', 'label' => 'Left']]),
            $this->searchFilter('Name or admission number'),
        ];
    }

    public function columns(ReportContext $c, array $filters): array
    {
        return [
            new Column('admission', 'Admission no', 'text', true, true),
            new Column('student', 'Student', 'text', true, true),
            new Column('class', 'Class', 'text', true, true),
            new Column('section', 'Section', 'text'),
            new Column('gender', 'Gender', 'text', true, true),
            new Column('status', 'Status', 'badge', true, true),
            new Column('preferred_name', 'Preferred name', 'text', false),
            new Column('house', 'House', 'text', false),
            new Column('enrolled', 'Enrolled on', 'date', false, true),
            new Column('date_of_birth', 'Date of birth', 'date', false, false, 'personal'),
            new Column('nationality', 'Nationality', 'text', false, false, 'personal'),
        ];
    }

    public function defaultSort(): Sort
    {
        return new Sort('student');
    }

    private static function ymd(mixed $value): ?string
    {
        return $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : ($value === null ? null : (string) $value);
    }

    public function authorize(ReportContext $c, array $filters): void
    {
        $this->refuseClassOutsideScope($c, $filters, $this->yearOf($filters));
    }

    /** @param  array<string, string>  $filters */
    protected function refuseClassOutsideScope(ReportContext $c, array $filters, ?int $yearId): void
    {
        if (isset($filters['class_id']) && ! $c->scope($yearId, self::SCHOOL_WIDE)->allowsClass((int) $filters['class_id'])) {
            throw new AuthorizationException('That class is outside your access.');
        }
    }

    public function source(ReportContext $c, ReportSpec $spec): ReportSource
    {
        $f = $spec->filters;
        $year = isset($f['year']) ? (int) $f['year'] : null;
        $classIds = $c->scope($year, self::SCHOOL_WIDE)->classIds();

        $query = Enrollment::query()
            ->select('student_enrollments.*')
            ->join('students', 'students.id', '=', 'student_enrollments.student_id')
            ->join('classes', 'classes.id', '=', 'student_enrollments.class_id')
            ->join('year_groups', 'year_groups.id', '=', 'classes.year_group_id')
            ->where('student_enrollments.status', '!=', 'transferred')
            ->when($year !== null, fn ($q) => $q->where('student_enrollments.academic_year_id', $year))
            ->when($classIds !== null, fn ($q) => $q->whereIn('student_enrollments.class_id', $classIds))
            ->when(isset($f['class_id']), fn ($q) => $q->where('student_enrollments.class_id', (int) $f['class_id']))
            ->when(isset($f['section_id']), fn ($q) => $q->where('year_groups.section_id', (int) $f['section_id']))
            ->when(isset($f['gender']), fn ($q) => $q->where('students.gender', $f['gender']))
            ->when(isset($f['status']), fn ($q) => $q->where('students.status', $f['status']))
            ->when(isset($f['search']), function ($q) use ($f) {
                $like = '%'.$f['search'].'%';
                $q->where(fn ($w) => $w->where('students.first_name', 'like', $like)->orWhere('students.last_name', 'like', $like)->orWhere('students.admission_number', 'like', $like));
            });

        return new QuerySource(
            $query,
            function (Collection $rows) {
                $rows->load(['student', 'schoolClass.yearGroup.section']);

                return $rows->map(fn (Enrollment $e) => [
                    'admission' => $e->student->admission_number,
                    'student' => "{$e->student->last_name}, {$e->student->first_name}",
                    'class' => $e->schoolClass->display_name,
                    'section' => $e->schoolClass->yearGroup->section->name,
                    'gender' => $e->student->gender === 'M' ? 'Male' : 'Female',
                    'status' => $e->student->status === 'active' ? 'Active' : 'Left',
                    'preferred_name' => $e->student->preferred_name,
                    'house' => $e->student->house,
                    'enrolled' => self::ymd($e->getAttribute('starts_on')),
                    'date_of_birth' => self::ymd($e->student->getAttribute('date_of_birth')),
                    'nationality' => $e->student->nationality,
                ])->all();
            },
            [
                'admission' => ['students.admission_number'],
                'student' => ['students.last_name', 'students.first_name'],
                'class' => ['year_groups.sort_order', 'classes.stream'],
                'gender' => ['students.gender'],
                'status' => ['students.status'],
                'enrolled' => ['student_enrollments.starts_on'],
            ],
            $spec->sort,
            $spec->dir,
            'student_enrollments.id',
            ['source' => null, 'problem' => null, 'notes' => []],
        );
    }
}
