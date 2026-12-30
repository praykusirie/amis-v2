<?php

namespace App\Modules\Planning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Assessment\Support\EntryKinds;
use App\Modules\Attendance\Models\SchoolClosure;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\Term;
use App\Modules\Planning\Actions\CopySchemeAction;
use App\Modules\Planning\Actions\DecideSchemeAction;
use App\Modules\Planning\Actions\ReopenSchemeRowAction;
use App\Modules\Planning\Actions\SaveSchemeRowAction;
use App\Modules\Planning\Actions\SetUpSchemeAction;
use App\Modules\Planning\Actions\SubmitSchemeAction;
use App\Modules\Planning\Exceptions\SchemeException;
use App\Modules\Planning\Http\Requests\SaveSchemeRowRequest;
use App\Modules\Planning\Models\LessonPlan;
use App\Modules\Planning\Models\SchemeRow;
use App\Modules\Planning\Support\PlanningAccess;
use App\Modules\Planning\Support\PlanningTerms;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The scheme editor for one class, subject and term, and the actions on it. Every action authorises through the policy first. */
class SchemeController extends Controller
{
    use AuthorizesRequests;

    public function show(Request $request, SchoolClass $class, Subject $subject): Response
    {
        ['year' => $year, 'terms' => $terms] = PlanningTerms::current();
        $term = PlanningTerms::pick($request, $terms);
        $class->loadMissing('yearGroup.section');
        $this->authorize('viewPair', [SchemeRow::class, $class, $subject, $term]);
        $user = $request->user();
        $access = PlanningAccess::for($user, $year->id);

        $closures = SchoolClosure::where('end_date', '>=', $term->start_date->toDateString())->where('start_date', '<=', $term->end_date->toDateString())->get(['start_date', 'end_date', 'reason']);
        $rows = SchemeRow::where(['term_id' => $term->id, 'class_id' => $class->id, 'subject_id' => $subject->id])->orderBy('week_no')->orderBy('day_no')->get();

        // Lesson plans are optional: one grouped count of the ones this user may see (their own drafts and submitted ones). Never part of any missing or coverage number.
        $lessonCounts = LessonPlan::whereIn('scheme_row_id', $rows->pluck('id'))->where(fn ($q) => $q->where('owner_id', $user->id)->orWhere('status', 'submitted'))
            ->selectRaw('scheme_row_id, count(*) as n')->groupBy('scheme_row_id')->pluck('n', 'scheme_row_id');

        return Inertia::render('planning/scheme', [
            'year' => $year->year_label,
            'class' => ['id' => $class->id, 'name' => $class->display_name, 'section' => $class->yearGroup->section->name],
            'subject' => ['id' => $subject->id, 'name' => $subject->name],
            'terms' => $terms->map(fn ($t) => ['id' => $t->id, 'name' => $t->name])->all(),
            'term' => ['id' => $term->id, 'name' => $term->name, 'start' => $term->start_date->toDateString(), 'end' => $term->end_date->toDateString()],
            'daily' => EntryKinds::level($class->yearGroup->section->code) === 'primary',
            'can_write' => $access->canWrite($class, $subject),
            'can_decide' => $access->canDecide($class),
            'copy_sources' => SchemeRow::where(['class_id' => $class->id, 'subject_id' => $subject->id])->where('term_id', '!=', $term->id)->distinct()->pluck('term_id')
                ->map(fn ($id) => $terms->firstWhere('id', $id))->filter()->map(fn ($t) => ['id' => $t->id, 'name' => $t->name])->values()->all(),
            'rows' => $rows->map(function (SchemeRow $r) use ($closures, $user, $lessonCounts) {
                $start = $r->week_start?->toDateString();
                $end = $r->week_end?->toDateString() ?? $start;
                $closure = $r->row_type === 'teaching' && $start !== null
                    ? $closures->first(fn ($c) => $c->start_date->toDateString() <= $end && $c->end_date->toDateString() >= $start)?->reason : null;

                return [
                    'id' => $r->id, 'week_no' => $r->week_no, 'day_no' => $r->day_no, 'week_start' => $start, 'week_end' => $r->week_end?->toDateString(), 'row_type' => $r->row_type,
                    'topic' => $r->topic, 'subtopic' => $r->subtopic, 'objective' => $r->objective, 'activities' => $r->activities, 'resources' => $r->resources,
                    'assessment_notes' => $r->assessment_notes, 'reflection' => $r->reflection,
                    'status' => $r->status, 'decision_note' => $r->decision_note, 'version' => $r->version, 'closure' => $closure,
                    'mine' => $r->owner_id === $user->id || $r->updated_by === $user->id,
                    'lessons' => (int) ($lessonCounts[$r->id] ?? 0),
                ];
            })->values()->all(),
        ]);
    }

    public function setup(Request $request, SchoolClass $class, Subject $subject, SetUpSchemeAction $action): RedirectResponse
    {
        $term = $this->term($request);
        $created = $action->execute($class, $subject, $term, $request->user());

        return back()->with('message', $created === 0 ? 'Nothing to add: every week is already set up.' : "Set up {$created} ".($created === 1 ? 'row.' : 'rows.'));
    }

    public function update(SaveSchemeRowRequest $request, SchemeRow $row, SaveSchemeRowAction $action): RedirectResponse
    {
        try {
            $action->execute($row, $request->safe()->except('version'), (int) $request->validated('version'), $request->user());
        } catch (SchemeException $e) {
            return back()->withErrors(['version' => $e->getMessage()]);
        }

        return back()->with('message', 'Row saved.');
    }

    public function submit(Request $request, SchoolClass $class, Subject $subject, SubmitSchemeAction $action): RedirectResponse
    {
        $r = $action->execute($class, $subject, $this->term($request), $request->user());

        return back()->with('message', "{$r['submitted']} submitted for approval".($r['skipped'] > 0 ? ", {$r['skipped']} left as drafts (no topic)." : '.'));
    }

    public function approve(Request $request, SchoolClass $class, Subject $subject, DecideSchemeAction $action): RedirectResponse
    {
        return $this->decide('approve', $request, $class, $subject, $action);
    }

    public function reject(Request $request, SchoolClass $class, Subject $subject, DecideSchemeAction $action): RedirectResponse
    {
        return $this->decide('reject', $request, $class, $subject, $action);
    }

    public function reopen(Request $request, SchemeRow $row, ReopenSchemeRowAction $action): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:10', 'max:1000']]);
        try {
            $action->execute($row, $data['note'], $request->user());
        } catch (SchemeException $e) {
            return back()->withErrors(['note' => $e->getMessage()]);
        }

        return back()->with('message', 'Row sent back to draft.');
    }

    public function copy(Request $request, SchoolClass $class, Subject $subject, CopySchemeAction $action): RedirectResponse
    {
        $from = Term::findOrFail((int) $request->validate(['from_term_id' => ['required', 'integer']])['from_term_id']);
        try {
            $n = $action->execute($class, $subject, $from, $this->term($request), $request->user());
        } catch (SchemeException $e) {
            return back()->withErrors(['from_term_id' => $e->getMessage()]);
        }

        return back()->with('message', "Copied {$n} ".($n === 1 ? 'row' : 'rows').' as drafts.');
    }

    private function decide(string $decision, Request $request, SchoolClass $class, Subject $subject, DecideSchemeAction $action): RedirectResponse
    {
        $data = $request->validate(['row_id' => ['nullable', 'integer'], 'note' => ['nullable', 'string', 'max:1000']]);
        try {
            $r = $action->execute($decision, $class, $subject, $this->term($request), $request->user(), isset($data['row_id']) ? [(int) $data['row_id']] : null, $data['note'] ?? null);
        } catch (SchemeException $e) {
            return back()->withErrors(['note' => $e->getMessage()]);
        }

        $own = $r['skipped_own'] > 0 ? " {$r['skipped_own']} left for someone else (you wrote or edited them)." : '';

        return back()->with('message', ($decision === 'approve' ? "Approved {$r['decided']}." : "Returned {$r['decided']} with your note.").$own);
    }

    /** The term of a write: must be a term of the current academic year. */
    private function term(Request $request): Term
    {
        ['terms' => $terms] = PlanningTerms::current();
        $id = $request->validate(['term_id' => ['required', 'integer']])['term_id'];

        return $terms->firstWhere('id', (int) $id) ?? abort(404);
    }
}
