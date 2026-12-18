<?php

namespace App\Modules\Assessment\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Assessment\Actions\ClearCpaRatingsAction;
use App\Modules\Assessment\Actions\SaveCpaRatingsAction;
use App\Modules\Assessment\Http\Requests\ClearCpaRatingsRequest;
use App\Modules\Assessment\Http\Requests\SaveCpaRatingsRequest;
use App\Modules\Assessment\Support\CpaGrid;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CpaController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request, CpaGrid $grid): Response
    {
        $this->authorize('results.save');
        $class = $request->filled('class_id') ? $request->integer('class_id') : null;
        $subject = $request->filled('subject_id') ? $request->integer('subject_id') : null;

        $props = $grid->build($request->user(), $class, $subject);
        if ($class !== null && $subject !== null) {
            abort_unless($props['term'] !== null && $grid->allowed($request->user(), $props['term']['id'], $class, $subject), 403);
        }

        return Inertia::render('assessment/cpa/index', $props + ['selection' => ['class_id' => $class, 'subject_id' => $subject]]);
    }

    public function store(SaveCpaRatingsRequest $request, SaveCpaRatingsAction $action): JsonResponse
    {
        return response()->json($action->execute($request->validated(), $request->user()));
    }

    public function clear(ClearCpaRatingsRequest $request, ClearCpaRatingsAction $action): JsonResponse
    {
        return response()->json($action->execute($request->validated(), $request->user()));
    }
}
