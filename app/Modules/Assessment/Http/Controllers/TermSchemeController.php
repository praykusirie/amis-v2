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
        $ids = VisibleSections::for($request->user())->pluck('id');

        // The current term and the later ones of the same year, per level. No pickers, no history.
        $terms = CurrentLevelTerm::with('levelTerm.term')->get()->flatMap(
            fn (CurrentLevelTerm $pointer) => LevelTerm::with('term.academicYear')
                ->where('level', $pointer->level)
                ->where('status', 'open')
                ->whereHas('term', fn ($q) => $q
                    ->where('academic_year_id', $pointer->levelTerm->term->academic_year_id)
                    ->where('sort_order', '>=', $pointer->levelTerm->term->sort_order))
                ->get()
                ->sortBy('term.sort_order')
                ->values()
        )->values();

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
