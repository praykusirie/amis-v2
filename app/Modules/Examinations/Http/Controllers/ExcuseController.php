<?php

namespace App\Modules\Examinations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Examinations\Actions\DecideExcuseAction;
use App\Modules\Examinations\Actions\RequestExcuseAction;
use App\Modules\Examinations\Exceptions\ExamException;
use App\Modules\Examinations\Http\Requests\DecideExcuseRequest;
use App\Modules\Examinations\Http\Requests\StoreExcuseRequest;
use App\Modules\Examinations\Models\ExaminationExcuseRequest;
use App\Modules\Examinations\Models\ExaminationSubmission;
use App\Modules\Examinations\Support\ExamOptions;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** A teacher's late requests, and the decision on one. */
class ExcuseController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', ExaminationSubmission::class);
        $user = $request->user();

        return Inertia::render('examinations/excuses', [
            'excuses' => ExaminationExcuseRequest::where('teacher_id', $user->id)->with(['window:id,title', 'schoolClass.yearGroup', 'subject:id,name'])
                ->latest('id')->limit(100)->get()->map(fn (ExaminationExcuseRequest $e) => [
                    'id' => $e->id, 'window' => $e->window->title, 'class' => $e->schoolClass->display_name, 'subject' => $e->subject->name,
                    'reason' => $e->reason, 'status' => $e->status, 'note' => $e->review_note, 'used' => $e->used_at !== null, 'expired' => $e->expired(),
                ]),
            'windows' => ExamOptions::closedWindows($user),
            'pairs' => ExamOptions::pairs($user),
        ]);
    }

    public function store(StoreExcuseRequest $request, RequestExcuseAction $action): RedirectResponse
    {
        try {
            $action->execute($request->user(), $request->validated());
        } catch (ExamException $e) {
            return back()->withErrors([$e->field => $e->getMessage()]);
        }

        return to_route('exams.excuses.index')->with('message', 'Request sent.');
    }

    public function decide(DecideExcuseRequest $request, ExaminationExcuseRequest $excuse, DecideExcuseAction $action): RedirectResponse
    {
        try {
            $action->execute($request->user(), $excuse, $request->validated('decision'), $request->validated('note'));
        } catch (ExamException $e) {
            return back()->withErrors([$e->field => $e->getMessage()]);
        }

        return back()->with('message', $request->validated('decision') === 'approved' ? 'Request approved.' : 'Request refused.');
    }
}
