<?php

namespace App\Modules\Planning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Planning\Actions\CreateLessonPlanAction;
use App\Modules\Planning\Actions\SaveLessonPlanAction;
use App\Modules\Planning\Actions\SubmitLessonPlanAction;
use App\Modules\Planning\Exceptions\LessonPlanException;
use App\Modules\Planning\Http\Requests\SaveLessonPlanRequest;
use App\Modules\Planning\Models\FrameworkCode;
use App\Modules\Planning\Models\LessonPlan;
use App\Modules\Planning\Models\SchemeRow;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Optional lesson plans under a scheme row. A plan the viewer may not see is a 404, never a 403, so its id tells nothing. */
class LessonPlanController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request, SchemeRow $row): Response
    {
        $row->loadMissing(['schoolClass.yearGroup.section', 'subject', 'term']);
        $this->authorize('view', $row);
        $user = $request->user();

        $plans = LessonPlan::where('scheme_row_id', $row->id)->where(fn ($q) => $q->where('owner_id', $user->id)->orWhere('status', 'submitted'))
            ->with('owner:id,name')->orderBy('lesson_no')->get(['id', 'lesson_no', 'topic', 'status', 'owner_id', 'timing_minutes', 'updated_at']);

        return Inertia::render('planning/lessons', [
            'row' => [
                'id' => $row->id, 'week_no' => $row->week_no, 'day_no' => $row->day_no, 'topic' => $row->topic, 'row_type' => $row->row_type,
                'class' => $row->schoolClass->display_name, 'class_id' => $row->class_id, 'subject' => $row->subject->name, 'subject_id' => $row->subject_id, 'term_id' => $row->term_id,
            ],
            'can_create' => $row->row_type === 'teaching' && $user->can('update', $row),
            'plans' => $plans->map(fn (LessonPlan $p) => [
                'id' => $p->id, 'lesson_no' => $p->lesson_no, 'topic' => $p->topic, 'status' => $p->status, 'timing_minutes' => $p->timing_minutes,
                'mine' => $p->owner_id === $user->id, 'owner' => $p->owner_id === $user->id ? null : $p->owner->name,
                'updated' => $p->updated_at?->timezone('Africa/Dar_es_Salaam')->format('j M Y'),
            ])->values()->all(),
        ]);
    }

    public function store(Request $request, SchemeRow $row, CreateLessonPlanAction $action): RedirectResponse
    {
        try {
            $plan = $action->execute($row, $request->user());
        } catch (LessonPlanException $e) {
            return back()->withErrors(['form' => $e->getMessage()]);
        }

        return to_route('planning.lessons.show', $plan)->with('message', 'Lesson plan started as a draft.');
    }

    public function show(Request $request, LessonPlan $plan): Response
    {
        $this->visible($request, $plan);
        $plan->load(['schoolClass', 'subject', 'objectives', 'frameworkCodes:id']);
        $editable = $plan->status === 'draft' && $request->user()->can('update', $plan);

        return Inertia::render('planning/lesson', [
            'plan' => [
                'id' => $plan->id, 'scheme_row_id' => $plan->scheme_row_id, 'week_no' => $plan->week_no, 'day_no' => $plan->day_no, 'lesson_no' => $plan->lesson_no,
                'class' => $plan->schoolClass->display_name, 'subject' => $plan->subject->name,
                'topic' => $plan->topic, 'timing_minutes' => $plan->timing_minutes, 'status' => $plan->status, 'version' => $plan->version,
                ...$plan->only(LessonPlan::TEXT_FIELDS),
                'objectives' => $plan->objectives->map(fn ($o) => ['kind' => $o->kind, 'text' => $o->text])->values()->all(),
                'framework_code_ids' => $plan->frameworkCodes->pluck('id')->all(),
            ],
            'mine' => $plan->owner_id === $request->user()->id,
            'can_edit' => $editable,
            'can_reopen' => $plan->status === 'submitted' && $request->user()->can('update', $plan),
            // Empty unless this subject has active codes (Mathematics only, and only once the owner has sent the list): the picker hides itself.
            'codes' => FrameworkCode::where('is_active', true)->where('subject_id', $plan->subject_id)->orderBy('code')->get(['id', 'code', 'title'])->all(),
        ]);
    }

    public function update(SaveLessonPlanRequest $request, LessonPlan $plan, SaveLessonPlanAction $action): RedirectResponse
    {
        $this->visible($request, $plan);
        try {
            $action->execute($plan, $request->safe()->except('version'), (int) $request->validated('version'), $request->user());
        } catch (LessonPlanException $e) {
            return back()->withErrors(['form' => $e->getMessage()]);
        }

        return back()->with('message', 'Lesson plan saved.');
    }

    public function submit(Request $request, LessonPlan $plan, SubmitLessonPlanAction $action): RedirectResponse
    {
        return $this->move('submitted', 'Lesson plan submitted. It is now read-only.', $request, $plan, $action);
    }

    public function reopen(Request $request, LessonPlan $plan, SubmitLessonPlanAction $action): RedirectResponse
    {
        return $this->move('draft', 'Lesson plan reopened as a draft.', $request, $plan, $action);
    }

    private function move(string $to, string $message, Request $request, LessonPlan $plan, SubmitLessonPlanAction $action): RedirectResponse
    {
        $this->visible($request, $plan);
        try {
            $action->execute($to, $plan, $request->user());
        } catch (LessonPlanException $e) {
            return back()->withErrors(['form' => $e->getMessage()]);
        }

        return back()->with('message', $message);
    }

    private function visible(Request $request, LessonPlan $plan): void
    {
        abort_unless($request->user()->can('view', $plan), 404);
    }
}
