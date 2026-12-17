<?php

namespace App\Modules\Assessment\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Assessment\Actions\StoreGradeScaleAction;
use App\Modules\Assessment\Http\Requests\StoreGradeScaleRequest;
use App\Modules\Assessment\Models\GradeScale;
use App\Modules\Assessment\Support\VisibleSections;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GradeScaleController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', GradeScale::class);
        $sections = VisibleSections::for($request->user());

        return Inertia::render('assessment/grade-scales/index', [
            'scales' => GradeScale::with(['bands' => fn ($q) => $q->orderByDesc('min_score')])
                ->whereIn('section_id', $sections->pluck('id'))
                ->orderBy('section_id')->orderBy('name')->orderByDesc('version')
                ->get(),
            'sections' => $sections,
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorize('create', GradeScale::class);

        // Looked up only among the visible sections, so another section's id looks the same as a missing one.
        $sections = VisibleSections::for($request->user());
        $from = GradeScale::with(['bands' => fn ($q) => $q->orderByDesc('min_score')])
            ->whereIn('section_id', $sections->pluck('id'))
            ->find($request->integer('from'));

        return Inertia::render('assessment/grade-scales/form', [
            'sections' => $sections,
            'from' => $from,
        ]);
    }

    public function store(StoreGradeScaleRequest $request, StoreGradeScaleAction $action): RedirectResponse
    {
        $action->execute($request->validated(), $request->user());

        return to_route('assessment.grade-scales.index')->with('message', 'Grade scale saved.');
    }
}
