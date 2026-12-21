<?php

namespace App\Modules\Reporting\Reports;

use App\Modules\Core\Models\ClassStaff;
use App\Modules\Core\Models\TeacherAssignment;
use App\Modules\Reporting\Contracts\ReportSource;
use App\Modules\Reporting\Support\Column;
use App\Modules\Reporting\Support\Filter;
use App\Modules\Reporting\Support\FilterOptions;
use App\Modules\Reporting\Support\QuerySource;
use App\Modules\Reporting\Support\ReportContext;
use App\Modules\Reporting\Support\ReportGroup;
use App\Modules\Reporting\Support\ReportSpec;
use App\Modules\Reporting\Support\Sort;
use Illuminate\Database\Eloquent\Collection;

/** (e) Who teaches which subject in which class, for an academic year. A teacher sees only their own rows. The homeroom column shows today's class staff (class staff has no year). */
class TeachingAssignments extends BaseReport
{
    public function key(): string
    {
        return 'teaching-assignments';
    }

    public function group(): ReportGroup
    {
        return ReportGroup::Teaching;
    }

    public function title(): string
    {
        return 'Teaching assignments';
    }

    public function description(): string
    {
        return 'Teacher, class and subject for an academic year.';
    }

    public function ability(): string
    {
        return 'classes.view';
    }

    public function filters(ReportContext $c): array
    {
        return [
            $this->yearFilter($c),
            new Filter('section_id', 'Section', 'select', FilterOptions::sections()),
            new Filter('class_id', 'Class', 'id', FilterOptions::classes($c->scope(null))),
            new Filter('subject_id', 'Subject', 'id', FilterOptions::subjects($c->scope(null))),
            $this->searchFilter('Teacher'),
        ];
    }

    public function columns(ReportContext $c, array $filters): array
    {
        return [
            new Column('teacher', 'Teacher', 'text', true, true),
            new Column('class', 'Class', 'text', true, true),
            new Column('subject', 'Subject', 'text', true, true),
            new Column('year', 'Academic year', 'text', true, true),
            new Column('class_role', 'Class role today', 'text', true),
        ];
    }

    public function defaultSort(): Sort
    {
        return new Sort('teacher');
    }

    public function authorize(ReportContext $c, array $filters): void
    {
        $this->refuseClassOutsideScope($c, $filters, isset($filters['year']) ? (int) $filters['year'] : null);
    }

    public function source(ReportContext $c, ReportSpec $spec): ReportSource
    {
        $f = $spec->filters;
        $year = isset($f['year']) ? (int) $f['year'] : null;
        $scope = $c->scope($year);
        $classIds = $scope->classIds();

        $query = TeacherAssignment::query()
            ->select('teacher_assignments.*')
            ->join('users', 'users.id', '=', 'teacher_assignments.user_id')
            ->join('classes', 'classes.id', '=', 'teacher_assignments.class_id')
            ->join('year_groups', 'year_groups.id', '=', 'classes.year_group_id')
            ->join('subjects', 'subjects.id', '=', 'teacher_assignments.subject_id')
            ->join('academic_years', 'academic_years.id', '=', 'teacher_assignments.academic_year_id')
            ->when($year !== null, fn ($q) => $q->where('teacher_assignments.academic_year_id', $year))
            ->when($classIds !== null, fn ($q) => $q->whereIn('teacher_assignments.class_id', $classIds))
            ->when($scope->ownRowsOnly(), fn ($q) => $q->where('teacher_assignments.user_id', $c->user->id))
            ->when(isset($f['class_id']), fn ($q) => $q->where('teacher_assignments.class_id', (int) $f['class_id']))
            ->when(isset($f['subject_id']), fn ($q) => $q->where('teacher_assignments.subject_id', (int) $f['subject_id']))
            ->when(isset($f['section_id']), fn ($q) => $q->where('year_groups.section_id', (int) $f['section_id']))
            ->when(isset($f['search']), fn ($q) => $q->where('users.name', 'like', '%'.$f['search'].'%'));

        return new QuerySource(
            $query,
            function (Collection $rows) {
                $rows->load(['user:id,name', 'schoolClass.yearGroup', 'subject:id,name', 'academicYear:id,year_label']);
                $roles = ClassStaff::whereIn('class_id', $rows->pluck('class_id'))->whereIn('user_id', $rows->pluck('user_id'))->get(['class_id', 'user_id', 'role'])
                    ->mapWithKeys(fn ($s) => ["{$s->class_id}:{$s->user_id}" => ucfirst($s->role)]);

                return $rows->map(fn (TeacherAssignment $a) => [
                    'teacher' => $a->user->name,
                    'class' => $a->schoolClass->display_name,
                    'subject' => $a->subject->name,
                    'year' => $a->academicYear->year_label,
                    'class_role' => $roles["{$a->class_id}:{$a->user_id}"] ?? '',
                ])->all();
            },
            [
                'teacher' => ['users.name'],
                'class' => ['year_groups.sort_order', 'classes.stream'],
                'subject' => ['subjects.name'],
                'year' => ['academic_years.start_date'],
            ],
            $spec->sort,
            $spec->dir,
            'teacher_assignments.id',
            ['source' => null, 'problem' => null, 'notes' => []],
        );
    }
}
