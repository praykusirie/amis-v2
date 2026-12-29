<?php

namespace App\Modules\Assessment\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Assessment\Actions\SaveSubjectCommentsAction;
use App\Modules\Assessment\Actions\SuggestCommentsAction;
use App\Modules\Assessment\Http\Requests\SaveSubjectCommentsRequest;
use App\Modules\Assessment\Http\Requests\SuggestCommentsRequest;
use App\Modules\Assessment\Support\CommentGrid;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The subject comment grid (secondary only): whoever may enter that subject's marks for the class. */
class SubjectCommentController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request, CommentGrid $grid): Response
    {
        $this->authorize('results.save');
        $class = $request->filled('class_id') ? $request->integer('class_id') : null;
        $subject = $request->filled('subject_id') ? $request->integer('subject_id') : null;

        $props = $grid->build($request->user(), true, $class, $subject);
        // A class or subject the user may not write for is refused, not shown as an empty grid.
        $row = $class === null ? null : collect($props['classes'])->firstWhere('id', $class);
        abort_if($class !== null && $row === null, 403);
        $offered = $row === null ? [] : $row['subjects'];
        abort_if($subject !== null && $row !== null && ! in_array($subject, array_column($offered, 'id'), true), 403);

        return Inertia::render('assessment/comments/subject', $props + ['selection' => ['class_id' => $class, 'subject_id' => $subject]]);
    }

    public function store(SaveSubjectCommentsRequest $request, SaveSubjectCommentsAction $action): JsonResponse
    {
        return response()->json($action->execute($request->validated(), $request->user()));
    }

    public function suggest(SuggestCommentsRequest $request, SuggestCommentsAction $action): JsonResponse
    {
        // A subject comment is for one subject; the action refuses a request without one.
        abort_if($request->input('subject_id') === null, 422, 'Choose a subject.');

        return response()->json(['suggestions' => $action->execute($request->validated(), $request->user())]);
    }
}
