<?php

namespace App\Modules\Reporting\Reports;

use App\Modules\Assessment\Models\NumericScore;
use App\Modules\Assessment\Support\EntryKinds;
use App\Modules\Assessment\Support\MarkRoster;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Reporting\Contracts\ReportSource;
use App\Modules\Reporting\Support\Column;
use App\Modules\Reporting\Support\ComputedSource;
use App\Modules\Reporting\Support\Filter;
use App\Modules\Reporting\Support\FilterOptions;
use App\Modules\Reporting\Support\QuerySource;
use App\Modules\Reporting\Support\ReportContext;
use App\Modules\Reporting\Support\ReportGroup;
use App\Modules\Reporting\Support\ReportSpec;
use App\Modules\Reporting\Support\Sort;
use Illuminate\Database\Eloquent\Collection;

/**
 * (c) The assessments a student was marked absent for, in one class and term. These are the absence marks of the marks sheets;
 * daily attendance does not exist until the attendance module, so this is not a register.
 */
class AssessmentAbsences extends BaseReport
{
    public function key(): string
    {
        return 'assessment-absences';
    }

    public function group(): ReportGroup
    {
        return ReportGroup::Attendance;
    }

    public function title(): string
    {
        return 'Assessment absences by class and term';
    }

    public function description(): string
    {
        return 'Which students were marked absent for which assessment. Daily attendance reports come with the attendance module.';
    }

    public function ability(): string
    {
        return 'results.save';
    }

    public function filters(ReportContext $c): array
    {
        return [
            $this->yearFilter($c),
            $this->termFilter($c),
            new Filter('class_id', 'Class', 'id', FilterOptions::classes($c->scope(null)), null, true),
            new Filter('subject_id', 'Subject', 'id', FilterOptions::subjects($c->scope(null))),
            $this->searchFilter('Student'),
        ];
    }

    public function columns(ReportContext $c, array $filters): array
    {
        return [
            new Column('admission', 'Admission no', 'text', true, true),
            new Column('student', 'Student', 'text', true, true),
            new Column('subject', 'Subject', 'text', true, true),
            new Column('assessment', 'Assessment', 'text', true, true),
        ];
    }

    public function defaultSort(): Sort
    {
        return new Sort('student');
    }

    public function authorize(ReportContext $c, array $filters): void
    {
        $this->refuseClassOutsideScope($c, $filters, $this->yearOf($filters));
    }

    public function source(ReportContext $c, ReportSpec $spec): ReportSource
    {
        $f = $spec->filters;
        $meta = ['source' => null, 'problem' => null, 'notes' => ['These are absence marks from the marks sheets, not daily attendance.']];
        $empty = fn (string $why) => new ComputedSource([], $spec->sort, $spec->dir, ['problem' => $why] + $meta);

        $class = isset($f['class_id']) ? SchoolClass::with('yearGroup.section')->find((int) $f['class_id']) : null;
        $yearId = $this->yearOf($f);
        if ($class === null || ! isset($f['term_id']) || $yearId === null) {
            return $empty('Choose a term and a class to see this report.');
        }
        if (! $c->scope($yearId)->allowsClass($class->id)) {
            return $empty('You do not have access to this class.');
        }
        $code = $class->yearGroup->section->code;
        $levelTermId = in_array('numeric', EntryKinds::for($code), true)
            ? LevelTerm::where('term_id', (int) $f['term_id'])->where('level', EntryKinds::level($code))->value('id')
            : null;
        if ($levelTermId === null) {
            return $empty('Absence marks are only kept for classes that enter marks, in a term that is set up for them.');
        }

        $allowed = $c->scope($yearId)->subjectIds($class->id);
        $query = NumericScore::query()
            ->select(['numeric_scores.id', 'students.admission_number', 'students.first_name', 'students.last_name', 'subjects.name as subject_name', 'scheme_components.label as component_label'])
            ->join('students', 'students.id', '=', 'numeric_scores.student_id')
            ->join('subjects', 'subjects.id', '=', 'numeric_scores.subject_id')
            ->join('scheme_components', 'scheme_components.id', '=', 'numeric_scores.scheme_component_id')
            ->where('numeric_scores.level_term_id', $levelTermId)
            ->where('numeric_scores.status', 'absent')
            ->whereIn('numeric_scores.student_id', MarkRoster::classStudentIds($class, $yearId))
            ->when($allowed !== null, fn ($q) => $q->whereIn('numeric_scores.subject_id', $allowed))
            ->when(isset($f['subject_id']), fn ($q) => $q->where('numeric_scores.subject_id', (int) $f['subject_id']))
            ->when(isset($f['search']), function ($q) use ($f) {
                $like = '%'.$f['search'].'%';
                $q->where(fn ($w) => $w->where('students.first_name', 'like', $like)->orWhere('students.last_name', 'like', $like)->orWhere('students.admission_number', 'like', $like));
            });

        return new QuerySource(
            $query,
            fn (Collection $rows) => $rows->map(fn (NumericScore $r) => [
                'admission' => $r->getAttribute('admission_number'),
                'student' => $r->getAttribute('last_name').', '.$r->getAttribute('first_name'),
                'subject' => $r->getAttribute('subject_name'),
                'assessment' => $r->getAttribute('component_label'),
            ])->all(),
            [
                'admission' => ['students.admission_number'],
                'student' => ['students.last_name', 'students.first_name'],
                'subject' => ['subjects.name'],
                'assessment' => ['scheme_components.sort'],
            ],
            $spec->sort,
            $spec->dir,
            'numeric_scores.id',
            $meta,
        );
    }
}
