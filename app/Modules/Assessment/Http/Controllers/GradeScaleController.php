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

        $from = GradeScale::with(['bands' => fn ($q) => $q->orderByDesc('min_score')])->find($request->integer('from'));
        if ($from) {
            $this->authorize('update', $from);
        }

        return Inertia::render('assessment/grade-scales/form', [
            'sections' => VisibleSections::for($request->user()),
            'from' => $from,
        ]);
    }

    public function store(StoreGradeScaleRequest $request, StoreGradeScaleAction $action): RedirectResponse
    {
        $action->execute($request->validated(), $request->user());

        return to_route('assessment.grade-scales.index')->with('message', 'Grade scale saved.');
    }
}
