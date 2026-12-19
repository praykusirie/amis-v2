<?php

namespace App\Modules\Assessment\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Assessment\Actions\ClearSkillRatingsAction;
use App\Modules\Assessment\Actions\SaveSkillRatingsAction;
use App\Modules\Assessment\Http\Requests\ClearSkillRatingsRequest;
use App\Modules\Assessment\Http\Requests\SaveSkillRatingsRequest;
use App\Modules\Assessment\Support\SkillGrid;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SkillController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request, SkillGrid $grid): Response
    {
        $this->authorize('results.save');
        $class = $request->filled('class_id') ? $request->integer('class_id') : null;

        $props = $grid->build($request->user(), $class);
        if ($class !== null) {
            abort_unless($props['term'] !== null && $grid->allowed($request->user(), $props['term']['id'], $class), 403);
        }

        return Inertia::render('assessment/skills/index', $props + ['selection' => ['class_id' => $class]]);
    }

    public function store(SaveSkillRatingsRequest $request, SaveSkillRatingsAction $action): JsonResponse
    {
        return response()->json($action->execute($request->validated(), $request->user()));
    }

    public function clear(ClearSkillRatingsRequest $request, ClearSkillRatingsAction $action): JsonResponse
    {
        return response()->json($action->execute($request->validated(), $request->user()));
    }
}
