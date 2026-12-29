<?php

namespace App\Modules\Assessment\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Assessment\Actions\SaveReportCommentsAction;
use App\Modules\Assessment\Actions\SuggestCommentsAction;
use App\Modules\Assessment\Http\Requests\SaveReportCommentsRequest;
use App\Modules\Assessment\Http\Requests\SuggestCommentsRequest;
use App\Modules\Assessment\Support\CommentGrid;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The whole-report (class) comment grid: homeroom and assistant of the class, and the leaders of its level. */
class ClassCommentController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request, CommentGrid $grid): Response
    {
        $this->authorize('results.save');
        $class = $request->filled('class_id') ? $request->integer('class_id') : null;

        $props = $grid->build($request->user(), false, $class, null);
        // A class the user may not write for is refused, not shown as an empty grid.
        abort_if($class !== null && ! collect($props['classes'])->contains('id', $class), 403);

        return Inertia::render('assessment/comments/class', $props + ['selection' => ['class_id' => $class]]);
    }

    public function store(SaveReportCommentsRequest $request, SaveReportCommentsAction $action): JsonResponse
    {
        return response()->json($action->execute($request->validated(), $request->user()));
    }

    public function suggest(SuggestCommentsRequest $request, SuggestCommentsAction $action): JsonResponse
    {
        return response()->json(['suggestions' => $action->execute(['subject_id' => null] + $request->validated(), $request->user())]);
    }
}
