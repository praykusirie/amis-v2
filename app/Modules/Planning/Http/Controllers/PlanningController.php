<?php

namespace App\Modules\Planning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\TeacherAssignment;
use App\Modules\Planning\Models\SchemeRow;
use App\Modules\Planning\Support\PlanningAccess;
use App\Modules\Planning\Support\PlanningTerms;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;

/** The planning list: the class and subject pairs the viewer may open, with the real count of rows by status for the chosen term. */
class PlanningController extends Controller
{
    use AuthorizesRequests;

    private const PAGE = 25;

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', SchemeRow::class);
        ['year' => $year, 'terms' => $terms] = PlanningTerms::current();
        $term = PlanningTerms::pick($request, $terms);
        $access = PlanningAccess::for($request->user(), $year->id);

        $pairs = TeacherAssignment::where('academic_year_id', $year->id)->with(['schoolClass.yearGroup.section', 'subject'])->get()
            ->unique(fn ($a) => "{$a->class_id}:{$a->subject_id}")
            ->filter(fn ($a) => $access->canView($a->schoolClass, $a->subject))->values();

        $by = SchemeRow::where('term_id', $term->id)->whereIn('row_type', SchemeRow::COUNTED_TYPES)
            ->whereIn('class_id', $pairs->pluck('class_id')->unique()->all())
            ->selectRaw('class_id, subject_id, status, count(*) as n')->groupBy('class_id', 'subject_id', 'status')->toBase()->get()
            ->groupBy(fn ($r) => "{$r->class_id}:{$r->subject_id}");

        $items = $pairs->map(function ($a) use ($by, $access) {
            $c = collect($by["{$a->class_id}:{$a->subject_id}"] ?? [])->pluck('n', 'status');
            $counts = collect(SchemeRow::STATUSES)->mapWithKeys(fn ($s) => [$s => (int) ($c[$s] ?? 0)])->all();

            return [
                'class_id' => $a->class_id, 'subject_id' => $a->subject_id, 'class' => $a->schoolClass->display_name, 'section' => $a->schoolClass->yearGroup->section->name,
                'subject' => $a->subject->name, 'counts' => $counts, 'total' => array_sum($counts), 'can_write' => $access->canWrite($a->schoolClass, $a->subject),
            ];
        })->sortBy([['class', 'asc'], ['subject', 'asc']])->values();

        $status = in_array($request->query('status'), [...SchemeRow::STATUSES, 'none'], true) ? (string) $request->query('status') : null;
        $classId = ctype_digit((string) $request->query('class_id')) ? (int) $request->query('class_id') : null;
        $filtered = $items
            ->when($classId !== null, fn ($c) => $c->where('class_id', $classId))
            ->when($status === 'none', fn ($c) => $c->where('total', 0))
            ->when($status !== null && $status !== 'none', fn ($c) => $c->filter(fn ($i) => $i['counts'][$status] > 0))->values();

        $page = max(1, (int) $request->query('page', 1));
        $paginator = new LengthAwarePaginator($filtered->forPage($page, self::PAGE)->values(), $filtered->count(), self::PAGE, $page, ['path' => $request->url(), 'query' => $request->query()]);

        return Inertia::render('planning/index', [
            'year' => $year->year_label,
            'terms' => $terms->map(fn ($t) => ['id' => $t->id, 'name' => $t->name])->all(),
            'term' => $term->id,
            'pairs' => $paginator,
            'classes' => $items->unique('class_id')->map(fn ($i) => ['id' => $i['class_id'], 'name' => $i['class']])->values()->all(),
            'kpi' => collect(SchemeRow::STATUSES)->mapWithKeys(fn ($s) => [$s => $items->sum(fn ($i) => $i['counts'][$s])])->all(),
            'chips' => ['all' => $items->count(), 'none' => $items->where('total', 0)->count()]
                + collect(SchemeRow::STATUSES)->mapWithKeys(fn ($s) => [$s => $items->filter(fn ($i) => $i['counts'][$s] > 0)->count()])->all(),
            'filters' => ['status' => $status, 'class_id' => $classId],
        ]);
    }
}
