<?php

namespace App\Modules\Assessment\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Assessment\Actions\StoreRatingScaleAction;
use App\Modules\Assessment\Http\Requests\StoreRatingScaleRequest;
use App\Modules\Assessment\Models\RatingScale;
use App\Modules\Assessment\Support\VisibleSections;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RatingScaleController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', RatingScale::class);
        $sections = VisibleSections::for($request->user());

        return Inertia::render('assessment/rating-scales/index', [
            'scales' => RatingScale::with(['options' => fn ($q) => $q->orderBy('sort')])
                ->whereIn('section_id', $sections->pluck('id'))
                ->orderBy('section_id')->orderBy('name')->orderByDesc('version')
                ->get(),
            'sections' => $sections,
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorize('create', RatingScale::class);

        $from = RatingScale::with(['options' => fn ($q) => $q->orderBy('sort')])->find($request->integer('from'));
        if ($from) {
            $this->authorize('update', $from);
        }

        return Inertia::render('assessment/rating-scales/form', [
            'sections' => VisibleSections::for($request->user()),
            'from' => $from,
        ]);
    }

    public function store(StoreRatingScaleRequest $request, StoreRatingScaleAction $action): RedirectResponse
    {
        $action->execute($request->validated(), $request->user());

        return to_route('assessment.rating-scales.index')->with('message', 'Rating scale saved.');
    }
}
