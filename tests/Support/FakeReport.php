<?php

namespace Tests\Support;

use App\Modules\Core\Models\Subject;
use App\Modules\Reporting\Contracts\ReportDefinition;
use App\Modules\Reporting\Contracts\ReportSource;
use App\Modules\Reporting\Support\Column;
use App\Modules\Reporting\Support\Filter;
use App\Modules\Reporting\Support\QuerySource;
use App\Modules\Reporting\Support\ReportContext;
use App\Modules\Reporting\Support\ReportGroup;
use App\Modules\Reporting\Support\ReportSpec;
use App\Modules\Reporting\Support\Sort;
use Illuminate\Database\Eloquent\Collection;

/** A report that exists only in the tests: proves a new definition needs nothing but this class and one registry line. */
final class FakeReport implements ReportDefinition
{
    public function key(): string
    {
        return 'fake-subjects';
    }

    public function group(): ReportGroup
    {
        return ReportGroup::Results;
    }

    public function title(): string
    {
        return 'Fake subjects';
    }

    public function description(): string
    {
        return 'A test report.';
    }

    public function ability(): string
    {
        return 'classes.view';
    }

    public function filters(ReportContext $c): array
    {
        return [new Filter('kind', 'Kind', 'select', [['value' => 'Academic', 'label' => 'Academic'], ['value' => 'Other', 'label' => 'Other']]), new Filter('search', 'Search', 'text')];
    }

    public function columns(ReportContext $c, array $filters): array
    {
        return [
            new Column('name', 'Name', 'text', true, true),
            new Column('code', 'Code', 'text', true),
            new Column('secret', 'Secret', 'text', false, false, 'sensitive', 'staff.manage'),
        ];
    }

    public function defaultSort(): Sort
    {
        return new Sort('name');
    }

    public function formats(): array
    {
        return ['csv', 'xlsx'];
    }

    public function authorize(ReportContext $c, array $filters): void {}

    public function source(ReportContext $c, ReportSpec $spec): ReportSource
    {
        $query = Subject::query()
            ->when(isset($spec->filters['kind']), fn ($q) => $q->where('subject_type', $spec->filters['kind']))
            ->when(isset($spec->filters['search']), fn ($q) => $q->where('name', 'like', '%'.$spec->filters['search'].'%'));

        return new QuerySource(
            $query,
            fn (Collection $rows) => $rows->map(fn (Subject $s) => ['name' => $s->name, 'code' => $s->code, 'secret' => "secret-{$s->id}"])->all(),
            ['name' => ['name']],
            $spec->sort,
            $spec->dir,
            'id',
            ['source' => null, 'problem' => null, 'notes' => []],
        );
    }
}
