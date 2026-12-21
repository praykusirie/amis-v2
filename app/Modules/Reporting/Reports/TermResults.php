<?php

namespace App\Modules\Reporting\Reports;

use App\Modules\Reporting\Contracts\ReportSource;
use App\Modules\Reporting\Support\Column;
use App\Modules\Reporting\Support\ComputedSource;
use App\Modules\Reporting\Support\Filter;
use App\Modules\Reporting\Support\FilterOptions;
use App\Modules\Reporting\Support\ReportContext;
use App\Modules\Reporting\Support\ReportGroup;
use App\Modules\Reporting\Support\ReportSpec;
use App\Modules\Reporting\Support\ResultsDataset;
use App\Modules\Reporting\Support\Sort;

/** (a) Subject finals, overall average, grade and whole-class rank for one class and term. Frozen for a released term, live otherwise. */
class TermResults extends BaseReport
{
    public function key(): string
    {
        return 'term-results';
    }

    public function group(): ReportGroup
    {
        return ReportGroup::Results;
    }

    public function title(): string
    {
        return 'Term results by class';
    }

    public function description(): string
    {
        return 'Each subject result, the overall average, grade and class rank for one class and term.';
    }

    public function ability(): string
    {
        return 'results.save';
    }

    public function filters(ReportContext $c): array
    {
        $scope = $c->scope(null);

        return [
            $this->yearFilter($c),
            $this->termFilter($c),
            new Filter('class_id', 'Class', 'id', FilterOptions::classes($scope), null, true),
            new Filter('subject_id', 'Subject', 'id', FilterOptions::subjects($scope)),
            $this->searchFilter('Student'),
        ];
    }

    public function columns(ReportContext $c, array $filters): array
    {
        $d = $this->dataset($c, $filters);
        $columns = [];
        if ($d->seesAll) {
            $columns[] = new Column('rank', 'Rank', 'number', true, true);
        }
        $columns[] = new Column('admission', 'Admission no', 'text', true, true);
        $columns[] = new Column('student', 'Student', 'text', true, true);
        $only = isset($filters['subject_id']) ? (int) $filters['subject_id'] : null;
        foreach ($d->subjects as $id => $name) {
            if ($only === null || $only === $id) {
                $columns[] = new Column("s{$id}", $name, 'number', true, true);
                $columns[] = new Column("s{$id}_grade", "{$name} grade", 'text', true);
            }
        }
        if ($d->seesAll) {
            $columns[] = new Column('overall', 'Overall average', 'number', true, true);
            $columns[] = new Column('overall_grade', 'Overall grade', 'text', true);
        }

        return $columns;
    }

    public function defaultSort(): Sort
    {
        return new Sort('rank');
    }

    public function authorize(ReportContext $c, array $filters): void
    {
        $this->refuseClassOutsideScope($c, $filters, $this->yearOf($filters));
    }

    public function source(ReportContext $c, ReportSpec $spec): ReportSource
    {
        $d = $this->dataset($c, $spec->filters);
        $meta = $this->meta($d);
        if ($d->class === null) {
            return new ComputedSource([], $spec->sort, $spec->dir, $meta);
        }

        $only = isset($spec->filters['subject_id']) ? (int) $spec->filters['subject_id'] : null;
        $visible = $only === null ? array_keys($d->students) : array_keys($d->subjectRoster($only));
        if ($only !== null) {
            $meta['notes'][] = ($hidden = count($d->students) - count($visible)) > 0
                ? "{$hidden} ".($hidden === 1 ? 'student does' : 'students do').' not take this subject and '.($hidden === 1 ? 'is' : 'are').' hidden.'
                : null;
            $meta['notes'] = array_values(array_filter($meta['notes']));
        }
        $search = mb_strtolower($spec->filters['search'] ?? '');

        $rows = [];
        foreach ($visible as $id) {
            $student = $d->students[$id];
            $name = "{$student->last_name}, {$student->first_name}";
            if ($search !== '' && ! str_contains(mb_strtolower($name.' '.$student->admission_number), $search)) {
                continue;
            }
            $row = ['rank' => $d->ranks[$id] ?? null, 'admission' => $student->admission_number, 'student' => $name];
            foreach ($d->subjects as $sid => $unused) {
                if ($only !== null && $only !== $sid) {
                    continue;
                }
                [$row["s{$sid}"], $row["s{$sid}_grade"]] = self::cell($d, $id, $sid);
            }
            $overall = $d->overalls[$id] ?? [];
            $row['overall'] = $overall['final'] ?? null;
            $row['overall_grade'] = $overall['grade'] ?? ($d->frozen && ! isset($overall['final']) && $this->anyNotFrozen($d, $id) ? 'Not frozen' : null);
            $rows[] = $row;
        }

        return new ComputedSource($rows, $spec->sort, $spec->dir, $meta);
    }

    /** @return array{0: int|float|string|null, 1: string|null} */
    private static function cell(ResultsDataset $d, int $studentId, int $subjectId): array
    {
        if ($d->isNotFrozen($studentId, $subjectId)) {
            return ['Not frozen', null];
        }
        $result = $d->results[$studentId][$subjectId] ?? null;
        if ($result === null) {
            return [null, null];
        }
        if ($result['mixed_versions'] ?? false) {
            return ['Mixed versions', null];
        }
        if ($result['not_calculable'] ?? false) {
            return ['Check scheme', null];
        }

        return [$result['final'] ?? null, $result['grade'] ?? null];
    }

    private function anyNotFrozen(ResultsDataset $d, int $studentId): bool
    {
        foreach (array_keys($d->notFrozen) as $key) {
            if (str_starts_with($key, $studentId.':')) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, mixed> */
    private function meta(ResultsDataset $d): array
    {
        return [
            'source' => $d->class === null ? null : ($d->frozen ? 'frozen' : 'live'),
            'problem' => $d->problem,
            'notes' => [],
        ];
    }

    /** @param  array<string, string>  $filters */
    private function dataset(ReportContext $c, array $filters): ResultsDataset
    {
        $key = 'results:'.($filters['class_id'] ?? '').':'.($filters['term_id'] ?? '').':'.($filters['year'] ?? '');

        return $c->memo($key, fn () => ResultsDataset::build($c, $filters));
    }
}
