<?php

namespace App\Modules\Reporting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Reporting\Contracts\ReportDefinition;
use App\Modules\Reporting\Support\ReportContext;
use App\Modules\Reporting\Support\ReportGroup;
use App\Modules\Reporting\Support\ReportRegistry;
use App\Modules\Reporting\Support\ReportSpec;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private readonly ReportRegistry $registry) {}

    /** One card per report the user may open in this group. */
    public function group(Request $request, string $group): Response
    {
        $enum = ReportGroup::from($group);
        $reports = $this->registry->inGroup($enum)->filter(fn (ReportDefinition $d) => $request->user()->can('view', $d))->values();
        abort_if($reports->isEmpty(), 403);

        return Inertia::render('reports/group', [
            'group' => ['key' => $enum->value, 'label' => $enum->label()],
            'reports' => $reports->map(fn (ReportDefinition $d) => [
                'key' => $d->key(), 'title' => $d->title(), 'description' => $d->description(),
                'href' => route('reports.show', ['group' => $enum->value, 'report' => $d->key()]),
            ])->all(),
        ]);
    }

    public function show(Request $request, string $group, string $report): Response
    {
        $def = $this->registry->find($group, $report);
        abort_if($def === null, 404);
        $this->authorize('view', $def);

        $c = new ReportContext($request->user());
        $spec = ReportSpec::parse($def, $c, $request->query());
        $def->authorize($c, $spec->filters);

        $filters = $c->filters($def);
        $missing = $spec->missing($filters);
        $source = $def->source($c, $spec);
        $meta = $source->meta();
        $shown = array_flip($spec->columns);
        $rows = $missing === [] ? array_map(fn (array $row) => array_intersect_key($row, $shown + ['id' => 0]), $source->page($spec->page, $spec->per)) : [];
        $total = $missing === [] ? $source->total() : 0;
        $paginator = new LengthAwarePaginator($rows, $total, $spec->per, $spec->page, ['path' => $request->url(), 'query' => $spec->toQuery()]);

        return Inertia::render('reports/show', [
            'report' => [
                'key' => $def->key(), 'group' => $def->group()->value, 'groupLabel' => $def->group()->label(),
                'title' => $def->title(), 'description' => $def->description(), 'formats' => $def->formats(),
            ],
            'csrf' => csrf_token(),
            'canExport' => $request->user()->can('export', $def),
            'filters' => array_map(fn ($f) => $f->toArray(), $filters),
            'values' => (object) $spec->filters,
            'explicit' => (object) $spec->explicit,
            'columns' => array_map(fn ($col) => $col->toArray() + ['visible' => in_array($col->key, $spec->columns, true)], $spec->available),
            'sort' => ['key' => $spec->sort, 'dir' => $spec->dir],
            'per' => $spec->per,
            'perOptions' => ReportSpec::PER_PAGE,
            'missing' => $missing,
            'meta' => $meta + ['source' => null, 'problem' => null, 'notes' => []],
            'rows' => $paginator,
            'query' => (object) $spec->toQuery(),
        ]);
    }
}
