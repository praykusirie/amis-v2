<?php

namespace App\Modules\Examinations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Examinations\Actions\ChangeCopiesAction;
use App\Modules\Examinations\Actions\SubmitPaperAction;
use App\Modules\Examinations\Exceptions\ExamException;
use App\Modules\Examinations\Http\Requests\ChangeCopiesRequest;
use App\Modules\Examinations\Http\Requests\ResubmitPaperRequest;
use App\Modules\Examinations\Http\Requests\SubmitPaperRequest;
use App\Modules\Examinations\Models\ExaminationSubmission;
use App\Modules\Examinations\Models\ExaminationWindow;
use App\Modules\Examinations\Support\ExamAccess;
use App\Modules\Examinations\Support\ExamOptions;
use App\Modules\Examinations\Support\ExamSettings;
use App\Modules\Homework\Support\HomeworkLimits;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/** A teacher's own exam papers (an admin sees everyone's) and the page of one paper. */
class SubmissionController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', ExaminationSubmission::class);
        $user = $request->user();
        $mine = ExaminationSubmission::query()->where('document_type', 'exam')->when(! ExamAccess::isAdmin($user), fn ($q) => $q->where('submitted_by', $user->id));
        $status = in_array($request->query('status'), ExaminationSubmission::STATUSES, true) ? (string) $request->query('status') : null;
        $counts = collect(ExaminationSubmission::STATUSES)->mapWithKeys(fn (string $s) => [$s => (clone $mine)->where('status', $s)->count()]);

        return Inertia::render('examinations/index', [
            'papers' => $mine->when($status, fn ($q) => $q->where('status', $status))->with(['schoolClass.yearGroup', 'subject:id,name'])
                ->latest('id')->paginate(25)->withQueryString()->through(fn (ExaminationSubmission $p) => $this->row($p)),
            'counts' => $counts->all() + ['all' => $counts->sum()],
            'filters' => ['status' => $status],
            'windows' => ExamOptions::openWindows($user),
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorize('viewAny', ExaminationSubmission::class);

        return Inertia::render('examinations/form', [
            'windows' => ExamOptions::openWindows($request->user())->concat(ExamOptions::excusedWindows($request->user()))->values(),
            'pairs' => ExamOptions::pairs($request->user()),
            'limits' => $this->limits(),
            'too_large' => $request->boolean('too_large'),
            'resubmit' => null,
        ]);
    }

    public function store(SubmitPaperRequest $request, SubmitPaperAction $action): RedirectResponse
    {
        try {
            $paper = $action->execute($request->user(), $request->safe()->except('file'), $request->file('file'));
        } catch (ExamException $e) {
            return back()->withErrors([$e->field => $e->getMessage()]);
        }

        return to_route('exams.show', $paper)->with('message', 'Sent for review.');
    }

    public function resubmit(Request $request, ExaminationSubmission $paper): Response
    {
        $this->authorize('resubmit', $paper);
        abort_unless($paper->status === 'rejected', 404);

        return Inertia::render('examinations/form', [
            'windows' => [], 'pairs' => [], 'limits' => $this->limits(), 'too_large' => $request->boolean('too_large'),
            'resubmit' => [
                'uuid' => $paper->uuid, 'title' => $paper->title, 'class' => $paper->schoolClass->display_name, 'subject' => $paper->subject->name,
                'copies' => $paper->copies_required, 'instructions' => $paper->printing_instructions, 'comment' => $paper->reviewer_comment,
            ],
        ]);
    }

    public function resubmitStore(ResubmitPaperRequest $request, ExaminationSubmission $paper, SubmitPaperAction $action): RedirectResponse
    {
        try {
            $new = $action->execute($request->user(), $request->safe()->except('file'), $request->file('file'), $paper);
        } catch (ExamException $e) {
            return back()->withErrors([$e->field => $e->getMessage()]);
        }

        return to_route('exams.show', $new)->with('message', 'Sent for review again.');
    }

    public function show(Request $request, ExaminationSubmission $paper): Response
    {
        $this->authorize('view', $paper);
        $user = $request->user();
        $paper->load(['schoolClass.yearGroup.section', 'subject:id,name', 'submitter:id,name', 'reviewer:id,name']);
        $next = ExaminationSubmission::where('revision_of', $paper->id)->value('uuid');
        $mine = $paper->submitted_by === $user->id;

        // A print coordinator gets what printing needs and whose copies they are: no file name, no review, no other versions.
        $full = ExamAccess::seesReview($user, $paper);

        return Inertia::render('examinations/show', [
            'paper' => $this->row($paper) + [
                'instructions' => $paper->printing_instructions,
                'file_name' => $full ? $paper->original_filename : null,
                'size_kb' => (int) ceil($paper->file_size / 1024),
                'submitted_by' => $paper->submitter?->name,
                'comment' => $full ? $paper->reviewer_comment : null,
                'reviewed_by' => $full ? $paper->reviewer?->name : null,
                'reviewed_at' => $full ? $paper->reviewed_at?->copy()->setTimezone(ExaminationWindow::TZ)->format('d M Y H:i') : null,
                'replaces' => ! $full || $paper->revision_of === null ? null : ExaminationSubmission::whereKey($paper->revision_of)->value('uuid'),
                'replaced_by' => $full ? $next : null,
            ],
            'can_review' => ! $mine && $paper->document_type === 'exam' && $paper->status === 'submitted' && $user->can('review', $paper),
            'can_resubmit' => $mine && $paper->document_type === 'exam' && $paper->status === 'rejected' && $next === null
                && $paper->academic_year_id === ExamAccess::currentYearId() && $user->can('resubmit', $paper),
            'back' => $this->listOf($paper, $user),
            'can_change_copies' => $paper->status === 'submitted' && $user->can('changeCopies', $paper),
            'max_copies' => ExamSettings::maxCopies(),
            // Who downloaded and when is for administrators only.
            'downloads' => ExamAccess::isAdmin($user) ? AuditEvent::where('entity_type', 'examination_submission')->where('entity_id', (string) $paper->id)
                ->where('action', 'examinations.downloaded')->latest('id')->limit(50)->get()
                ->map(fn (AuditEvent $e) => ['name' => $e->actor_name, 'at' => Carbon::parse($e->created_at)->setTimezone(ExaminationWindow::TZ)->format('d M Y H:i')])->values() : null,
        ]);
    }

    public function copies(ChangeCopiesRequest $request, ExaminationSubmission $paper, ChangeCopiesAction $action): RedirectResponse
    {
        try {
            $action->execute($request->user(), $paper, (int) $request->validated('copies_required'));
        } catch (ExamException $e) {
            return back()->withErrors([$e->field => $e->getMessage()]);
        }

        return back()->with('message', 'Copies updated.');
    }

    /** @return array{title: string, href: string} the list this person came from */
    private function listOf(ExaminationSubmission $paper, User $user): array
    {
        if ($paper->submitted_by === $user->id && $user->can('viewAny', ExaminationSubmission::class)) {
            return $paper->document_type === 'exam' ? ['title' => 'Exam papers', 'href' => '/exams'] : ['title' => 'Print worksheets', 'href' => '/exams/worksheets'];
        }
        if (! in_array($paper->status, ['approved', 'printed'], true) || ! $user->can('viewPrintQueue', ExaminationSubmission::class)) {
            return ['title' => 'Review papers', 'href' => '/exams/review'];
        }

        return ['title' => 'Print queue', 'href' => '/exams/print'];
    }

    /** @return array{max_mb: int|float|string, types: list<string>, max_copies: int} */
    private function limits(): array
    {
        return ['max_mb' => HomeworkLimits::mb(ExamSettings::maxBytes()), 'types' => ExamSettings::examTypes(), 'max_copies' => ExamSettings::maxCopies()];
    }

    /** @return array<string, mixed> */
    private function row(ExaminationSubmission $p): array
    {
        return [
            'uuid' => $p->uuid, 'title' => $p->title, 'type' => $p->document_type, 'status' => $p->status,
            'class' => $p->schoolClass->display_name, 'subject' => $p->subject->name, 'copies' => $p->copies_required, 'copies_printed' => $p->copies_printed,
            'needed_by' => $p->needed_by->toDateString(),
            'past_needed_by' => $p->status !== 'printed' && $p->needed_by->toDateString() < Carbon::now(ExaminationWindow::TZ)->toDateString(),
        ];
    }
}
