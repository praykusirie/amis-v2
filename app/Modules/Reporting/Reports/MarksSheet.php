<?php

namespace App\Modules\Reporting\Reports;

use App\Modules\Assessment\Models\SchemeComponent;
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
use Illuminate\Auth\Access\AuthorizationException;

/**
 * (b) The marks sheet of one subject: every assessment, the weighted parts, the final and grade. A released term is built from the
 * frozen snapshot payload (its component scores), never from the live score rows, so a later edit cannot change it.
 */
class MarksSheet extends BaseReport
{
    public function key(): string
    {
        return 'marks-sheet';
    }

    public function group(): ReportGroup
    {
        return ReportGroup::Results;
    }

    public function title(): string
    {
        return 'Class marks sheet by subject';
    }

    public function description(): string
    {
        return 'Every assessment mark, weighted part, final and grade for one subject of one class.';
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
            new Filter('subject_id', 'Subject', 'id', FilterOptions::subjects($c->scope(null)), null, true),
            $this->searchFilter('Student'),
        ];
    }

    public function columns(ReportContext $c, array $filters): array
    {
        $columns = [
            new Column('rank', 'Rank in subject', 'number', true, true),
            new Column('admission', 'Admission no', 'text', true, true),
            new Column('student', 'Student', 'text', true, true),
        ];
        $d = $this->dataset($c, $filters);
        if ($d->class === null || ! isset($filters['subject_id'])) {
            return $columns;
        }
        [$components, $parts] = $this->shape($d, (int) $filters['subject_id']);
        foreach ($components as $key => $label) {
            $columns[] = new Column("c_{$key}", $label, 'number', true, true);
        }
        foreach ($parts as $name => $label) {
            $columns[] = new Column("p_{$name}", $label, 'number');
        }
        $columns[] = new Column('final', 'Final', 'number', true, true);
        $columns[] = new Column('grade', 'Grade', 'text');
        $columns[] = new Column('missing', 'Missing assessments', 'text', false);
        $columns[] = new Column('subjects_taken', 'Subjects taken', 'text', false);

        return $columns;
    }

    public function defaultSort(): Sort
    {
        return new Sort('rank');
    }

    public function authorize(ReportContext $c, array $filters): void
    {
        $this->refuseClassOutsideScope($c, $filters, $this->yearOf($filters));
        if (isset($filters['class_id'], $filters['subject_id']) && ! $c->scope($this->yearOf($filters))->allowsSubject((int) $filters['class_id'], (int) $filters['subject_id'])) {
            throw new AuthorizationException('That subject is outside your access.');
        }
    }

    public function source(ReportContext $c, ReportSpec $spec): ReportSource
    {
        $d = $this->dataset($c, $spec->filters);
        $meta = ['source' => $d->class === null ? null : ($d->frozen ? 'frozen' : 'live'), 'problem' => $d->problem, 'notes' => []];
        if ($d->class === null || ! isset($spec->filters['subject_id'])) {
            return new ComputedSource([], $spec->sort, $spec->dir, $meta);
        }

        $subjectId = (int) $spec->filters['subject_id'];
        $roster = $d->subjectRoster($subjectId);
        $hidden = count($d->students) - count($roster);
        if ($hidden > 0) {
            $meta['notes'][] = "{$hidden} ".($hidden === 1 ? 'student does' : 'students do').' not take this subject and '.($hidden === 1 ? 'is' : 'are').' hidden.';
        }
        [$components, $parts] = $this->shape($d, $subjectId);
        $finals = [];
        foreach (array_keys($roster) as $id) {
            $r = $d->results[$id][$subjectId] ?? null;
            $finals[$id] = $r !== null && ! ($r['mixed_versions'] ?? false) && ! ($r['not_calculable'] ?? false) ? ($r['final'] ?? null) : null;
        }
        $ranks = ResultsDataset::rank($finals);
        $taken = $d->subjectsTaken();
        $search = mb_strtolower($spec->filters['search'] ?? '');

        $rows = [];
        foreach (array_keys($roster) as $id) {
            $s = $d->students[$id];
            $name = "{$s->last_name}, {$s->first_name}";
            if ($search !== '' && ! str_contains(mb_strtolower($name.' '.$s->admission_number), $search)) {
                continue;
            }
            $row = ['rank' => $ranks[$id] ?? null, 'admission' => $s->admission_number, 'student' => $name, 'subjects_taken' => $taken[$id] ?? ''];
            $r = $d->results[$id][$subjectId] ?? null;
            if ($d->isNotFrozen($id, $subjectId)) {
                $row['final'] = 'Not frozen';
            } elseif ($r !== null && ($r['mixed_versions'] ?? false)) {
                $row['final'] = 'Mixed versions';
            } elseif ($r !== null && ($r['not_calculable'] ?? false)) {
                $row['final'] = 'Check scheme';
            } elseif ($r !== null) {
                $absent = $r['absent'] ?? [];
                $missing = [];
                foreach ($components as $key => $label) {
                    if (in_array($key, $absent, true)) {
                        $row["c_{$key}"] = 'Absent';
                        $missing[] = "{$label} (absent)";
                    } elseif (isset($r['scores'][$key])) {
                        $row["c_{$key}"] = $r['scores'][$key];
                    } else {
                        $missing[] = $label;
                    }
                }
                foreach (array_keys($parts) as $name) {
                    $row["p_{$name}"] = $r['parts'][$name] ?? null;
                }
                $row['final'] = $r['final'] ?? null;
                $row['grade'] = $r['grade'] ?? null;
                $row['missing'] = implode(', ', $missing);
            }
            $rows[] = $row;
        }

        return new ComputedSource($rows, $spec->sort, $spec->dir, $meta);
    }

    /**
     * Component keys and part names found in the results of this subject (a frozen payload names its own scheme version).
     *
     * @return array{0: array<string, string>, 1: array<string, string>}
     */
    private function shape(ResultsDataset $d, int $subjectId): array
    {
        $versionIds = [];
        $partNames = [];
        foreach ($d->results as $bySubject) {
            if (isset($bySubject[$subjectId])) {
                $r = $bySubject[$subjectId];
                if (! empty($r['scheme_version_id'])) {
                    $versionIds[(int) $r['scheme_version_id']] = true;
                }
                foreach (array_keys($r['parts'] ?? []) as $name) {
                    $partNames[$name] = true;
                }
            }
        }
        $components = SchemeComponent::whereIn('scheme_version_id', array_keys($versionIds))->orderBy('scheme_version_id')->orderBy('sort')->get(['key', 'label', 'group_key']);
        $labels = [];
        foreach ($components as $component) {
            $labels[$component->key] ??= $component->label;
        }
        $parts = [];
        foreach (array_keys($partNames) as $name) {
            $parts[$name] = ($labels[$name] ?? $name).' (weighted)';
        }

        return [$labels, $parts];
    }

    /** @param  array<string, string>  $filters */
    private function dataset(ReportContext $c, array $filters): ResultsDataset
    {
        $key = 'results:'.($filters['class_id'] ?? '').':'.($filters['term_id'] ?? '').':'.($filters['year'] ?? '');

        return $c->memo($key, fn () => ResultsDataset::build($c, $filters));
    }
}
