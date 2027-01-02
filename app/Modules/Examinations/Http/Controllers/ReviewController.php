<?php

namespace App\Modules\Examinations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Examinations\Actions\ChangePaperStatusAction;
use App\Modules\Examinations\Exceptions\ExamException;
use App\Modules\Examinations\Http\Requests\ReviewPaperRequest;
use App\Modules\Examinations\Models\ExaminationExcuseRequest;
use App\Modules\Examinations\Models\ExaminationSubmission;
use App\Modules\Examinations\Support\ExamAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** What waits for this reviewer: exam papers and late requests of their sections (all for an admin), never their own. */
class ReviewController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request): Response
    {
        $this->authorize('viewReviewQueue', ExaminationSubmission::class);
        $user = $request->user();

        return Inertia::render('examinations/review', [
            'papers' => ExaminationSubmission::where('document_type', 'exam')->where('status', 'submitted')->where('submitted_by', '!=', $user->id)
                ->whereHas('schoolClass.yearGroup', fn (Builder $q) => $this->inScope($q, $user))
                ->with(['schoolClass.yearGroup', 'subject:id,name', 'submitter:id,name'])->orderBy('needed_by')->orderBy('id')->paginate(25)
                ->through(fn (ExaminationSubmission $p) => [
                    'uuid' => $p->uuid, 'title' => $p->title, 'class' => $p->schoolClass->display_name, 'subject' => $p->subject->name,
                    'teacher' => $p->submitter?->name, 'copies' => $p->copies_required, 'needed_by' => $p->needed_by->toDateString(),
                ]),
            'excuses' => ExaminationExcuseRequest::where('status', 'pending')->where('teacher_id', '!=', $user->id)
                // A past year's approval would already be expired, so its request is not offered.
                ->whereHas('window', fn (Builder $q) => $this->inScope($q, $user)->where('academic_year_id', ExamAccess::currentYearId()))
                ->with(['window:id,title', 'teacher:id,name', 'schoolClass.yearGroup', 'subject:id,name'])->oldest('id')->limit(100)->get()
                ->map(fn (ExaminationExcuseRequest $e) => [
                    'id' => $e->id, 'teacher' => $e->teacher?->name, 'window' => $e->window->title, 'class' => $e->schoolClass->display_name,
                    'subject' => $e->subject->name, 'reason' => $e->reason,
                ]),
        ]);
    }

    public function decide(ReviewPaperRequest $request, ExaminationSubmission $paper, ChangePaperStatusAction $action): RedirectResponse
    {
        try {
            $action->review($request->user(), $paper, $request->validated('decision'), $request->validated('comment'));
        } catch (ExamException $e) {
            return back()->withErrors([$e->field => $e->getMessage()]);
        }

        return to_route('exams.review')->with('message', $request->validated('decision') === 'approved' ? 'Paper approved.' : 'Paper rejected.');
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query  a query on something with a section_id
     * @return Builder<TModel>
     */
    private function inScope(Builder $query, User $user): Builder
    {
        return ExamAccess::isAdmin($user) ? $query : $query->whereIn('section_id', ExamAccess::sectionIds($user));
    }
}
