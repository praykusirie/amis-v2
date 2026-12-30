<?php

namespace App\Modules\Portal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Assessment\Services\ParentResults;
use App\Modules\Portal\Support\PortalChild;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** A child's results, only through ParentResults (4d rule). The page gets subject, mark, grade and term: no comments, parts, rank or teacher. */
class PortalResultsController extends Controller
{
    public function __invoke(Request $request, string $id, ParentResults $results): Response
    {
        $child = PortalChild::resolve($request, $id);
        $byTerm = $results->forChild($request->user(), $child['id'])['results'] ?? [];

        $labels = $byTerm === [] ? collect() : DB::table('level_terms as lt')
            ->join('terms as t', 't.id', '=', 'lt.term_id')->join('academic_years as y', 'y.id', '=', 't.academic_year_id')
            ->whereIn('lt.id', array_keys($byTerm))->get(['lt.id', 't.name as term', 'y.year_label'])
            ->mapWithKeys(fn ($r) => [(int) $r->id => "{$r->year_label} - {$r->term}"]);

        $terms = collect($byTerm)->sortKeysDesc()->map(fn (array $subjects, int $levelTermId) => [
            'id' => $levelTermId, 'label' => $labels[$levelTermId] ?? 'Term',
            'rows' => collect($subjects)->map(fn (array $r) => [
                'subject' => $r['subject'], 'mark' => $r['final'] ?? null, 'grade' => $r['grade'] ?? ($r['descriptor'] ?? null),
            ])->sortBy('subject')->values()->all(),
        ])->values()->all();

        return Inertia::render('portal/results', ['child' => $child, 'switcher' => PortalChild::switcher($request), 'terms' => $terms]);
    }
}
