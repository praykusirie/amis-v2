<?php

namespace App\Modules\Assessment\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Assessment\Actions\ClearMarksAction;
use App\Modules\Assessment\Actions\SaveMarksAction;
use App\Modules\Assessment\Actions\SetAbsenceAction;
use App\Modules\Assessment\Http\Requests\ClearMarksRequest;
use App\Modules\Assessment\Http\Requests\SaveMarksRequest;
use App\Modules\Assessment\Http\Requests\SetAbsenceRequest;
use App\Modules\Assessment\Support\AbsenceSheet;
use App\Modules\Assessment\Support\MarkGrid;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MarkController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request, MarkGrid $grid): Response
    {
        $this->authorize('results.save');
        $term = $request->filled('term') ? $request->integer('term') : null;
        $class = $request->filled('class_id') ? $request->integer('class_id') : null;
        $subject = $request->filled('subject_id') ? $request->integer('subject_id') : null;

        $props = $grid->build($request->user(), $term, $class, $subject);
        if ($class !== null && $subject !== null) {
            abort_unless($props['term'] !== null && $grid->allowed($request->user(), $props['term']['id'], $class, $subject), 403);
        }

        return Inertia::render('assessment/marks/index', $props + ['selection' => ['class_id' => $class, 'subject_id' => $subject]]);
    }

    public function absences(Request $request, AbsenceSheet $absences): Response
    {
        $this->authorize('results.save');
        $class = $request->filled('class_id') ? $request->integer('class_id') : null;
        abort_if($class !== null && ! $absences->allowed($request->user(), $class), 403);

        return Inertia::render('assessment/absences/index', $absences->build($request->user(), $class) + ['selection' => ['class_id' => $class]]);
    }

    public function store(SaveMarksRequest $request, SaveMarksAction $action): JsonResponse
    {
        return response()->json($action->execute($request->validated(), $request->user()));
    }

    public function absence(SetAbsenceRequest $request, SetAbsenceAction $action): JsonResponse
    {
        return response()->json($action->execute($request->validated(), $request->user()));
    }

    public function clear(ClearMarksRequest $request, ClearMarksAction $action): JsonResponse
    {
        return response()->json($action->execute($request->validated(), $request->user()));
    }
}
