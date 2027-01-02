<?php

namespace App\Modules\Examinations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\Section;
use App\Modules\Examinations\Actions\AdjustCopiesAction;
use App\Modules\Examinations\Actions\ChangePaperStatusAction;
use App\Modules\Examinations\Exceptions\ExamException;
use App\Modules\Examinations\Http\Requests\AdjustCopiesRequest;
use App\Modules\Examinations\Http\Requests\MarkPrintedRequest;
use App\Modules\Examinations\Http\Requests\ReprintRequest;
use App\Modules\Examinations\Models\ExaminationSubmission;
use App\Modules\Examinations\Models\ExaminationWindow;
use App\Modules\Examinations\Support\ExamAccess;
use App\Modules\Examinations\Support\ExamSettings;
use App\Modules\Examinations\Support\PrintQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** What the print coordinator prints: how many copies, and by when. The teacher's name says who collects the copies; no email, file name or review comment. */
class PrintController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request): Response|RedirectResponse
    {
        $this->authorize('viewPrintQueue', ExaminationSubmission::class);
        $user = $request->user();
        $status = $request->query('tab') === 'printed' ? 'printed' : 'approved';
        $section = $request->integer('section') ?: null;
        $today = PrintQueue::today();
        $jobs = PrintQueue::query($user, $status)
            ->when($section, fn (Builder $q) => $q->whereHas('schoolClass.yearGroup', fn (Builder $g) => $g->where('section_id', $section)))
            ->with(['schoolClass.yearGroup', 'subject:id,name', 'printer:id,name', 'submitter:id,name']);
        $status === 'printed' ? $jobs->latest('printed_at')->latest('id') : $jobs->orderBy('needed_by')->orderBy('id');

        $papers = $jobs->paginate(50)->withQueryString();
        // Printing the last job on a page would otherwise show "nothing to print" while earlier pages still wait.
        if ($papers->currentPage() > $papers->lastPage()) {
            $request->session()->reflash(); // the message from the action that emptied the page has one more hop to make

            return redirect()->to($papers->url($papers->lastPage()));
        }

        return Inertia::render('examinations/print', [
            'papers' => $papers->through(fn (ExaminationSubmission $p) => [
                'uuid' => $p->uuid, 'title' => $p->title, 'type' => $p->document_type, 'class' => $p->schoolClass->display_name, 'subject' => $p->subject->name, 'teacher' => $p->submitter?->name,
                'copies' => $p->copies_required, 'copies_printed' => $p->copies_printed, 'needed_by' => $p->needed_by->toDateString(),
                'past_needed_by' => $p->status === 'approved' && $p->needed_by->toDateString() < $today, 'instructions' => $p->printing_instructions,
                'printed_by' => $p->printer?->name, 'printed_at' => $p->printed_at?->copy()->setTimezone(ExaminationWindow::TZ)->format('d M Y H:i'),
                'print_count' => $p->print_count, 'batch' => $p->print_batch,
            ]),
            'counts' => [
                'waiting' => PrintQueue::query($user, 'approved')->count(),
                'late' => PrintQueue::query($user, 'approved')->where('needed_by', '<', $today)->count(),
                'printed' => PrintQueue::query($user, 'printed')->count(),
            ],
            'sections' => Section::when(! ExamAccess::isAdmin($user), fn ($q) => $q->whereIn('id', ExamAccess::sectionIds($user)))
                ->orderBy('sort_order')->get(['id', 'name']),
            'filters' => ['tab' => $status === 'printed' ? 'printed' : 'waiting', 'section' => $section],
            'max_copies' => ExamSettings::maxCopies(),
            'can_edit_copies' => $user->can('examinations.edit_copies'),
        ]);
    }

    public function mark(MarkPrintedRequest $request, ChangePaperStatusAction $action): RedirectResponse
    {
        try {
            $count = $action->markPrinted($request->user(), array_map('intval', array_column($request->validated('items'), 'copies_printed', 'uuid')));
        } catch (ExamException $e) {
            return back()->withErrors([$e->field => $e->getMessage()]);
        }

        return back()->with('message', $count === 1 ? 'Marked as printed.' : "{$count} jobs marked as printed.");
    }

    public function reprint(ReprintRequest $request, ExaminationSubmission $paper, ChangePaperStatusAction $action): RedirectResponse
    {
        try {
            $action->reprint($request->user(), $paper);
        } catch (ExamException $e) {
            return back()->withErrors([$e->field => $e->getMessage()]);
        }

        return back()->with('message', 'Reprint recorded.');
    }

    public function copies(AdjustCopiesRequest $request, ExaminationSubmission $paper, AdjustCopiesAction $action): RedirectResponse
    {
        try {
            $action->execute($request->user(), $paper, (int) $request->validated('copies_required'));
        } catch (ExamException $e) {
            return back()->withErrors([$e->field => $e->getMessage()]);
        }

        return back()->with('message', 'Copies updated.');
    }
}
