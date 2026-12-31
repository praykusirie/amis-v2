<?php

namespace App\Modules\Examinations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\TeacherAssignment;
use App\Modules\Examinations\Actions\ChangeCopiesAction;
use App\Modules\Examinations\Actions\SubmitPaperAction;
use App\Modules\Examinations\Exceptions\ExamException;
use App\Modules\Examinations\Http\Requests\ChangeCopiesRequest;
use App\Modules\Examinations\Http\Requests\SubmitPaperRequest;
use App\Modules\Examinations\Models\ExaminationSubmission;
use App\Modules\Examinations\Models\ExaminationWindow;
use App\Modules\Examinations\Support\ExamAccess;
use App\Modules\Examinations\Support\ExamSettings;
use App\Modules\Homework\Support\HomeworkLimits;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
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
        $mine = ExaminationSubmission::query()->when(! ExamAccess::isAdmin($user), fn ($q) => $q->where('submitted_by', $user->id));
        $status = in_array($request->query('status'), ExaminationSubmission::STATUSES, true) ? (string) $request->query('status') : null;
        $counts = collect(ExaminationSubmission::STATUSES)->mapWithKeys(fn (string $s) => [$s => (clone $mine)->where('status', $s)->count()]);

        return Inertia::render('examinations/index', [
            'papers' => $mine->when($status, fn ($q) => $q->where('status', $status))->with(['schoolClass.yearGroup', 'subject:id,name'])
                ->latest('id')->paginate(25)->withQueryString()->through(fn (ExaminationSubmission $p) => $this->row($p)),
            'counts' => $counts->all() + ['all' => $counts->sum()],
            'filters' => ['status' => $status],
            'windows' => $this->openWindows($user),
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorize('viewAny', ExaminationSubmission::class);

        return Inertia::render('examinations/form', [
            'windows' => $this->openWindows($request->user()),
            'pairs' => $this->pairs($request->user()),
            'limits' => ['max_mb' => HomeworkLimits::mb(ExamSettings::maxBytes()), 'types' => ExamSettings::examTypes(), 'max_copies' => ExamSettings::maxCopies()],
            'too_large' => $request->boolean('too_large'),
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

    public function show(Request $request, ExaminationSubmission $paper): Response
    {
        $this->authorize('view', $paper);
        $user = $request->user();
        $paper->load(['schoolClass.yearGroup.section', 'subject:id,name', 'submitter:id,name']);

        return Inertia::render('examinations/show', [
            'paper' => $this->row($paper) + [
                'instructions' => $paper->printing_instructions, 'file_name' => $paper->original_filename,
                'size_kb' => (int) ceil($paper->file_size / 1024), 'submitted_by' => $paper->submitter?->name,
            ],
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

    /** @return array<string, mixed> */
    private function row(ExaminationSubmission $p): array
    {
        return [
            'uuid' => $p->uuid, 'title' => $p->title, 'type' => $p->document_type, 'status' => $p->status,
            'class' => $p->schoolClass->display_name, 'subject' => $p->subject->name, 'copies' => $p->copies_required,
            'needed_by' => $p->needed_by->toDateString(),
            'past_needed_by' => $p->status !== 'printed' && $p->needed_by->toDateString() < Carbon::now(ExaminationWindow::TZ)->toDateString(),
        ];
    }

    /** @return Collection<int, array{id: int, title: string, section_id: int, section: string, closes: string, countdown: string}> windows taking papers now, for the sections this person teaches */
    private function openWindows(User $user): Collection
    {
        $sections = $this->pairs($user)->pluck('section_id')->unique();

        return ExaminationWindow::whereIn('section_id', $sections)->where('status', 'open')->where('opens_at', '<=', now())->where('closes_at', '>', now())
            ->with('section:id,name')->orderBy('closes_at')->get()->map(fn (ExaminationWindow $w) => [
                'id' => $w->id, 'title' => $w->title, 'section_id' => $w->section_id, 'section' => $w->section->name,
                'closes' => $w->closes_at->copy()->setTimezone(ExaminationWindow::TZ)->format('d M Y H:i'), 'countdown' => $w->countdown(),
            ])->values();
    }

    /** @return Collection<int, array{key: string, class_id: int, subject_id: int, section_id: int, label: string}> */
    private function pairs(User $user): Collection
    {
        $pair = fn (SchoolClass $c, Subject $s) => [
            'key' => "{$c->id}:{$s->id}", 'class_id' => $c->id, 'subject_id' => $s->id, 'section_id' => (int) $c->yearGroup->section_id, 'label' => "{$c->display_name}, {$s->name}",
        ];
        if (ExamAccess::isAdmin($user)) {
            $subjects = Subject::where('is_active', true)->get()->groupBy('section_id');

            return SchoolClass::with('yearGroup')->where('is_active', true)->get()->flatMap(fn (SchoolClass $c) => $subjects->get($c->yearGroup->section_id, collect())->map(fn (Subject $s) => $pair($c, $s)))
                ->sortBy('label')->values();
        }

        return TeacherAssignment::where('user_id', $user->id)->whereHas('academicYear', fn ($q) => $q->where('is_current', true))
            ->with(['schoolClass.yearGroup', 'subject'])->get()->filter(fn (TeacherAssignment $a) => $a->subject->is_active && $a->schoolClass->is_active)
            ->map(fn (TeacherAssignment $a) => $pair($a->schoolClass, $a->subject))->sortBy('label')->values();
    }
}
