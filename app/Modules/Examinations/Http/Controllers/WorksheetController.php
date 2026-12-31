<?php

namespace App\Modules\Examinations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Examinations\Actions\SubmitWorksheetAction;
use App\Modules\Examinations\Exceptions\ExamException;
use App\Modules\Examinations\Http\Requests\SubmitWorksheetRequest;
use App\Modules\Examinations\Models\ExaminationSubmission;
use App\Modules\Examinations\Support\ExamAccess;
use App\Modules\Examinations\Support\ExamOptions;
use App\Modules\Examinations\Support\ExamSettings;
use App\Modules\Examinations\Support\PrintQueue;
use App\Modules\Homework\Support\HomeworkLimits;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** A teacher's own worksheets sent to print (an admin sees everyone's). No review happens here. */
class WorksheetController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', ExaminationSubmission::class);
        $user = $request->user();
        $today = PrintQueue::today();

        return Inertia::render('examinations/worksheets', [
            'papers' => ExaminationSubmission::where('document_type', 'worksheet')->when(! ExamAccess::isAdmin($user), fn ($q) => $q->where('submitted_by', $user->id))
                ->with(['schoolClass.yearGroup', 'subject:id,name'])->latest('id')->paginate(25)->through(fn (ExaminationSubmission $p) => [
                    'uuid' => $p->uuid, 'title' => $p->title, 'type' => $p->document_type, 'status' => $p->status, 'class' => $p->schoolClass->display_name,
                    'subject' => $p->subject->name, 'copies' => $p->copies_required, 'needed_by' => $p->needed_by->toDateString(),
                    'past_needed_by' => $p->status !== 'printed' && $p->needed_by->toDateString() < $today,
                ]),
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorize('viewAny', ExaminationSubmission::class);

        return Inertia::render('examinations/worksheet-form', [
            'pairs' => ExamOptions::pairs($request->user()),
            'limits' => ['max_mb' => HomeworkLimits::mb(ExamSettings::maxBytes()), 'types' => ExamSettings::worksheetTypes(), 'max_copies' => ExamSettings::maxCopies()],
            'too_large' => $request->boolean('too_large'),
        ]);
    }

    public function store(SubmitWorksheetRequest $request, SubmitWorksheetAction $action): RedirectResponse
    {
        try {
            $paper = $action->execute($request->user(), $request->safe()->except('file'), $request->file('file'));
        } catch (ExamException $e) {
            return back()->withErrors([$e->field => $e->getMessage()]);
        }

        return to_route('exams.show', $paper)->with('message', 'Sent to the print queue.');
    }
}
