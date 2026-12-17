<?php

namespace App\Modules\Assessment\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Assessment\Actions\LinkSchemeAction;
use App\Modules\Assessment\Http\Requests\LinkSchemeRequest;
use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Assessment\Models\SchemeVersion;
use App\Modules\Assessment\Support\VisibleSections;
use App\Modules\Core\Models\CurrentLevelTerm;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\YearGroup;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TermSchemeController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', LevelTermScheme::class);
        $sections = VisibleSections::for($request->user());
        $ids = $sections->pluck('id');
        $levels = $sections->map(fn ($s) => in_array($s->code, ['early_years', 'primary'], true) ? 'primary' : 'secondary')->unique();

        // The current term and every later one, per level. No pickers, no history.
        $current = CurrentLevelTerm::with('levelTerm.term.academicYear')->whereIn('level', $levels)->get()
            ->mapWithKeys(fn (CurrentLevelTerm $pointer) => [$pointer->level => $pointer->levelTerm->term]);
        $terms = LevelTerm::with('term.academicYear')
            ->whereIn('level', $current->keys())
            ->where('status', 'open')
            ->get()
            ->filter(fn (LevelTerm $t) => $t->term->academic_year_id === $current[$t->level]->academic_year_id
                ? $t->term->sort_order >= $current[$t->level]->sort_order
                : $t->term->academicYear->start_date > $current[$t->level]->academicYear->start_date)
            ->sortBy([['level', 'asc'], ['term.academicYear.start_date', 'asc'], ['term.sort_order', 'asc']])
            ->values();

        return Inertia::render('assessment/term-schemes/index', [
            'terms' => $terms,
            'yearGroups' => YearGroup::with('section')->whereIn('section_id', $ids)->where('is_active', true)
                ->orderBy('section_id')->orderBy('sort_order')->get(),
            'versions' => SchemeVersion::with('scheme')
                ->whereHas('scheme', fn ($q) => $q->whereIn('section_id', $ids))
                ->orderBy('assessment_scheme_id')->orderByDesc('version')->get(),
            'links' => LevelTermScheme::whereIn('level_term_id', $terms->pluck('id'))
                ->whereHas('yearGroup', fn ($q) => $q->whereIn('section_id', $ids))
                ->get(),
        ]);
    }

    public function store(LinkSchemeRequest $request, LinkSchemeAction $action): RedirectResponse
    {
        $action->execute($request->validated(), $request->user());

        return back()->with('message', 'Scheme set for the term.');
    }
}
