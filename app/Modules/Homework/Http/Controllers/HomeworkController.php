<?php

namespace App\Modules\Homework\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\TeacherAssignment;
use App\Modules\Homework\Actions\CreateHomeworkAction;
use App\Modules\Homework\Actions\UpdateHomeworkAction;
use App\Modules\Homework\Actions\WithdrawHomeworkAction;
use App\Modules\Homework\Exceptions\HomeworkException;
use App\Modules\Homework\Http\Requests\HomeworkRequest;
use App\Modules\Homework\Models\HomeworkPost;
use App\Modules\Homework\Support\HomeworkAccess;
use App\Modules\Homework\Support\HomeworkLimits;
use App\Modules\Homework\Support\HomeworkTargets;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/** Staff screens for homework and worksheets. Parents never come here: the portal read (7b) goes through HomeworkTargets. */
class HomeworkController extends Controller
{
    use AuthorizesRequests;

    private const TZ = 'Africa/Dar_es_Salaam';

    private const PAGE = 25;

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', HomeworkPost::class);
        $year = AcademicYear::where('is_current', true)->firstOrFail();
        $access = HomeworkAccess::for($request->user(), $year->id);
        $today = Carbon::now(self::TZ)->toDateString();

        $all = HomeworkPost::where('academic_year_id', $year->id)->with(['schoolClass.yearGroup.section', 'subject', 'author:id,name'])->withCount('attachments')
            ->orderByDesc('created_at')->get()->filter(fn (HomeworkPost $p) => $access->canView($p))->values();

        $chip = in_array($request->query('show'), ['active', 'overdue', 'withdrawn'], true) ? (string) $request->query('show') : null;
        $overdue = fn (HomeworkPost $p) => $p->status === 'active' && $p->due_date !== null && $p->due_date->toDateString() < $today;
        $matched = match ($chip) {
            'active' => $all->where('status', 'active'),
            'overdue' => $all->filter($overdue),
            'withdrawn' => $all->where('status', 'withdrawn'),
            default => $all,
        };
        $shown = $matched->values();

        $page = max(1, (int) $request->query('page', 1));
        $paginator = new LengthAwarePaginator($shown->forPage($page, self::PAGE)->map(fn (HomeworkPost $p) => $this->row($p, $today))->values(), $shown->count(), self::PAGE, $page, ['path' => $request->url(), 'query' => $request->query()]);

        return Inertia::render('homework/index', [
            'year' => $year->year_label,
            'posts' => $paginator,
            'kpi' => [
                'active' => $all->where('status', 'active')->count(),
                'due_week' => $all->filter(fn (HomeworkPost $p) => $p->status === 'active' && $p->due_date !== null && $p->due_date->toDateString() >= $today && $p->due_date->toDateString() <= Carbon::now(self::TZ)->addDays(7)->toDateString())->count(),
                'overdue' => $all->filter($overdue)->count(),
                'withdrawn' => $all->where('status', 'withdrawn')->count(),
            ],
            'chips' => ['all' => $all->count(), 'active' => $all->where('status', 'active')->count(), 'overdue' => $all->filter($overdue)->count(), 'withdrawn' => $all->where('status', 'withdrawn')->count()],
            'filters' => ['show' => $chip],
            'can_post' => $this->pairs($request->user(), $year)->isNotEmpty(),
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorize('viewAny', HomeworkPost::class);
        $year = AcademicYear::where('is_current', true)->firstOrFail();
        $pairs = $this->pairs($request->user(), $year);
        abort_if($pairs->isEmpty(), 403);

        return Inertia::render('homework/form', ['post' => null, 'pairs' => $pairs->values(), 'limits' => HomeworkLimits::describe(), 'too_large' => $request->boolean('too_large')]);
    }

    public function store(HomeworkRequest $request, CreateHomeworkAction $action): RedirectResponse
    {
        try {
            $post = $action->execute($request->user(), $request->safe()->only(['class_id', 'subject_id', 'kind', 'title', 'instructions', 'due_date']), $request->uploads());
        } catch (HomeworkException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return to_route('homework.show', $post)->with('message', 'Posted.');
    }

    public function show(Request $request, HomeworkPost $post): Response
    {
        $this->authorize('view', $post);
        $post->load(['schoolClass.yearGroup.section', 'subject', 'author:id,name', 'attachments']);
        $access = HomeworkAccess::for($request->user(), $post->academic_year_id);

        return Inertia::render('homework/show', [
            'post' => $this->row($post, Carbon::now(self::TZ)->toDateString()) + [
                'instructions' => $post->instructions, 'withdraw_reason' => $access->canWithdraw($post) || $post->posted_by === $request->user()->id ? $post->withdraw_reason : null,
                'withdrawn_at' => $post->withdrawn_at?->setTimezone(self::TZ)->format('Y-m-d'), 'version' => $post->version,
                'attachments' => $post->attachments->map(fn ($a) => ['uuid' => $a->uuid, 'name' => $a->display_name, 'ext' => $a->ext, 'size_kb' => (int) ceil($a->size_bytes / 1024)])->all(),
            ],
            'visible_to' => HomeworkTargets::count($post),
            'can_edit' => $access->canEdit($post) && $post->status === 'active',
            'can_withdraw' => $access->canWithdraw($post) && $post->status === 'active',
            'can_download' => $access->canDownload($post),
        ]);
    }

    public function edit(Request $request, HomeworkPost $post): Response
    {
        $this->authorize('update', $post);
        abort_unless($post->status === 'active', 404);
        $post->load('attachments');

        return Inertia::render('homework/form', [
            'post' => [
                'uuid' => $post->uuid, 'kind' => $post->kind, 'title' => $post->title, 'instructions' => $post->instructions ?? '', 'due_date' => $post->due_date?->toDateString() ?? '',
                'version' => $post->version, 'label' => "{$post->schoolClass->display_name}, {$post->subject->name}",
                'attachments' => $post->attachments->map(fn ($a) => ['uuid' => $a->uuid, 'name' => $a->display_name, 'size_kb' => (int) ceil($a->size_bytes / 1024)])->all(),
            ],
            'pairs' => [], 'limits' => HomeworkLimits::describe(), 'too_large' => $request->boolean('too_large'),
        ]);
    }

    public function update(HomeworkRequest $request, HomeworkPost $post, UpdateHomeworkAction $action): RedirectResponse
    {
        try {
            $action->execute($request->user(), $post, $request->safe()->only(['kind', 'title', 'instructions', 'due_date']), (int) $request->validated('version'), $request->uploads(), (array) ($request->validated('detach') ?? []));
        } catch (HomeworkException $e) {
            return back()->withErrors(['form' => $e->getMessage()]);
        }

        return to_route('homework.show', $post)->with('message', 'Saved.');
    }

    public function withdraw(Request $request, HomeworkPost $post, WithdrawHomeworkAction $action): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        try {
            $action->execute($request->user(), $post, $data['reason']);
        } catch (HomeworkException $e) {
            return back()->withErrors(['reason' => $e->getMessage()]);
        }

        return back()->with('message', 'Withdrawn. Parents no longer see it.');
    }

    /** @return array<string, mixed> */
    private function row(HomeworkPost $p, string $today): array
    {
        $due = $p->due_date?->toDateString();

        return [
            'uuid' => $p->uuid, 'title' => $p->title, 'kind' => $p->kind, 'status' => $p->status, 'class' => $p->schoolClass->display_name, 'subject' => $p->subject->name,
            'section' => $p->schoolClass->yearGroup->section->name, 'author' => $p->author?->name, 'due_date' => $due, 'files' => (int) ($p->attachments_count ?? $p->attachments->count()),
            'due_state' => $p->status === 'active' && $due !== null ? ($due < $today ? 'overdue' : ($due === $today ? 'today' : null)) : null,
            'updated' => $p->updated_at->setTimezone(self::TZ)->format('Y-m-d'),
        ];
    }

    /**
     * The class and subject pairs this user may post to: their assigned pairs, plus for a head or admin every active subject of the level's classes.
     *
     * @return Collection<int, array{key: string, class_id: int, subject_id: int, label: string}>
     */
    private function pairs(User $user, AcademicYear $year): Collection
    {
        $access = HomeworkAccess::for($user, $year->id);
        $pairs = [];
        $add = function (SchoolClass $class, Subject $subject) use ($access, &$pairs): void {
            if ($access->canPost($class, $subject)) {
                $pairs["{$class->id}:{$subject->id}"] = ['key' => "{$class->id}:{$subject->id}", 'class_id' => $class->id, 'subject_id' => $subject->id, 'label' => "{$class->display_name}, {$subject->name}"];
            }
        };
        foreach (TeacherAssignment::where('academic_year_id', $year->id)->where('user_id', $user->id)->with(['schoolClass.yearGroup.section', 'subject'])->get() as $a) {
            $add($a->schoolClass, $a->subject);
        }
        if ($user->hasRole(['super_admin', 'admin', 'head_of_primary', 'head_of_secondary'])) {
            foreach (SchoolClass::with('yearGroup.section')->get() as $class) {
                foreach (Subject::where('section_id', $class->yearGroup->section_id)->where('is_active', true)->get() as $subject) {
                    $add($class, $subject);
                }
            }
        }

        return collect($pairs)->sortBy('label')->values();
    }
}
