<?php

namespace App\Modules\Planning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Planning\Models\SchemeRow;
use App\Modules\Planning\Support\PlanningOverview;
use App\Modules\Planning\Support\PlanningTerms;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;

/** The leaders' Planning overview: read only, counts only. Anyone who may decide in at least one class may open it; each pair shows only if they may decide for its class. */
class PlanningOverviewController extends Controller
{
    use AuthorizesRequests;

    private const PAGE = 25;

    public function index(Request $request): Response
    {
        $this->authorize('overview', SchemeRow::class);
        $user = $request->user();
        $admin = $user->hasRole(['admin', 'super_admin']);
        ['year' => $year, 'terms' => $terms] = PlanningTerms::current();
        // Year and term are set by the school: only an admin may look at another term.
        $term = $admin ? PlanningTerms::pick($request, $terms) : PlanningTerms::pick(new Request, $terms);

        $all = PlanningOverview::pairs($user, $term, $user->can('staff.view'));
        $sections = $all->unique('section_id')->map(fn ($p) => ['id' => $p['section_id'], 'name' => $p['section']])->sortBy('name')->values();
        $sectionId = null;
        if (($asked = $request->query('section')) !== null) {
            abort_unless(is_string($asked) && ctype_digit($asked) && $sections->contains('id', (int) $asked), 404);
            $sectionId = (int) $asked;
        }
        $scoped = $sectionId === null ? $all : $all->where('section_id', $sectionId)->values();

        $chip = in_array($request->query('chip'), PlanningOverview::CHIPS, true) ? (string) $request->query('chip') : null;
        $shown = $chip === null ? $scoped : $scoped->filter(fn ($p) => PlanningOverview::inChip($p, $chip))->values();
        $page = max(1, (int) $request->query('page', 1));
        $total = $scoped->sum('total');

        return Inertia::render('planning/overview', [
            'year' => $year->year_label, 'is_admin' => $admin,
            'terms' => $terms->map(fn ($t) => ['id' => $t->id, 'name' => $t->name])->all(),
            'term' => ['id' => $term->id, 'name' => $term->name],
            'sections' => $sections->all(),
            'names_shown' => $user->can('staff.view'),
            'pairs' => new LengthAwarePaginator($shown->forPage($page, self::PAGE)->values(), $shown->count(), self::PAGE, $page, ['path' => $request->url(), 'query' => $request->query()]),
            'kpi' => [
                'pairs' => $scoped->count(), 'missing' => $scoped->filter(fn ($p) => PlanningOverview::inChip($p, 'missing'))->count(), 'waiting' => (int) $scoped->sum('submitted'),
                'written_pct' => $total === 0 ? null : (int) round(100 * $scoped->sum('written') / $total), 'approved_pct' => $total === 0 ? null : (int) round(100 * $scoped->sum('approved') / $total),
            ],
            'chips' => ['all' => $scoped->count()] + collect(PlanningOverview::CHIPS)->mapWithKeys(fn ($c) => [$c => $scoped->filter(fn ($p) => PlanningOverview::inChip($p, $c))->count()])->all(),
            'filters' => ['chip' => $chip, 'section' => $sectionId],
        ]);
    }
}
