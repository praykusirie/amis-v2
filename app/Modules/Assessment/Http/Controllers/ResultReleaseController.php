<?php

namespace App\Modules\Assessment\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Assessment\Actions\ReleaseSectionResultsAction;
use App\Modules\Assessment\Actions\RetryFreezeAction;
use App\Modules\Assessment\Actions\WithdrawReleaseAction;
use App\Modules\Assessment\Http\Requests\ReleaseSectionRequest;
use App\Modules\Assessment\Http\Requests\RetryFreezeRequest;
use App\Modules\Assessment\Http\Requests\WithdrawReleaseRequest;
use App\Modules\Assessment\Models\ResultRelease;
use App\Modules\Assessment\Support\EntryKinds;
use App\Modules\Assessment\Support\ReleaseCounts;
use App\Modules\Assessment\Support\VisibleSections;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Section;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

class ResultReleaseController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request): Response
    {
        $user = $request->user();
        $this->authorize('viewAny', ResultRelease::class);

        $sections = VisibleSections::for($user)->filter(fn (Section $s) => $user->can('release', [ResultRelease::class, new LevelTerm(['level' => EntryKinds::level($s->code)]), $s]));
        $levels = $sections->map(fn (Section $s) => EntryKinds::level($s->code))->unique()->values();
        $terms = LevelTerm::with('term.academicYear')->whereIn('level', $levels)->get()
            ->sortByDesc(fn (LevelTerm $lt) => [$lt->term->academicYear->start_date->timestamp, $lt->term->sort_order, $lt->level])->values()->take(12);

        $wanted = (int) $request->query('level_term');
        $selected = $terms->firstWhere('id', $wanted) ?? $terms->firstWhere('status', 'closed') ?? $terms->first();

        return Inertia::render('assessment/releases/index', [
            'terms' => $terms->map(fn (LevelTerm $lt) => ['id' => $lt->id, 'label' => $this->label($lt), 'status' => $lt->status])->all(),
            'selected' => $selected === null ? null : ['id' => $selected->id, 'label' => $this->label($selected), 'status' => $selected->status],
            'sections' => $selected === null ? [] : $this->sectionRows($selected, $sections->filter(fn (Section $s) => EntryKinds::level($s->code) === $selected->level)->values(), $user),
        ]);
    }

    public function store(ReleaseSectionRequest $request, ReleaseSectionResultsAction $action): RedirectResponse
    {
        $levelTerm = LevelTerm::findOrFail((int) $request->validated('level_term_id'));
        try {
            $action->execute($levelTerm, Section::findOrFail((int) $request->validated('section_id')), $request->user());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['release' => $e->getMessage()]);
        }

        return back()->with('message', 'Results released.');
    }

    public function retry(RetryFreezeRequest $request, ResultRelease $release, RetryFreezeAction $action): RedirectResponse
    {
        try {
            $action->execute($release, $request->user());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['release' => $e->getMessage()]);
        }

        return back()->with('message', 'Freezing started again.');
    }

    public function withdraw(WithdrawReleaseRequest $request, ResultRelease $release, WithdrawReleaseAction $action): RedirectResponse
    {
        try {
            $action->execute($release, (string) $request->validated('reason'), $request->user());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['reason' => $e->getMessage()]);
        }

        return back()->with('message', 'Release withdrawn. Parents no longer see these results.');
    }

    private function label(LevelTerm $lt): string
    {
        return "{$lt->term->academicYear->year_label}, {$lt->term->name}, ".ucfirst($lt->level);
    }

    /**
     * @param  Collection<int, Section>  $sections
     * @return list<array<string, mixed>>
     */
    private function sectionRows(LevelTerm $levelTerm, $sections, User $user): array
    {
        $releases = ResultRelease::where('level_term_id', $levelTerm->id)->get()->keyBy('section_id');
        $rows = [];
        foreach ($sections as $section) {
            /** @var ResultRelease|null $release */
            $release = $releases->get($section->id);
            $classes = ReleaseCounts::classes($levelTerm, $section);
            $state = match (true) {
                $release === null => 'not_released',
                $release->withdrawn_at !== null => 'withdrawn',
                default => $release->status,
            };
            $blocked = $levelTerm->status !== 'closed' ? 'Close the term before releasing results.' : null;
            $rows[] = [
                'id' => $section->id,
                'name' => $section->name,
                'state' => $state,
                'release_id' => $release?->id,
                'released_at' => $release?->released_at?->toIso8601String(),
                'withdrawn_at' => $release?->withdrawn_at?->toIso8601String(),
                'withdraw_reason' => $release?->withdrawn_at !== null ? $release->withdraw_reason : null,
                'classes' => $classes,
                'totals' => [
                    'pupils' => array_sum(array_column($classes, 'pupils')),
                    'pupils_without_marks' => array_sum(array_column($classes, 'pupils_without_marks')),
                    'results' => array_sum(array_column($classes, 'results')),
                    'frozen' => array_sum(array_column($classes, 'frozen')),
                    'classes_with_marks' => count(array_filter($classes, fn (array $c) => $c['results'] > 0)),
                ],
                'progress' => $release === null || $release->status === 'released' ? null : ['total' => $release->pupils_total, 'done' => $release->pupils_done, 'results' => $release->snapshots_written],
                'not_frozen' => $release?->status === 'released' ? $release->skipped_not_calculable : null,
                'can_retry' => $release !== null && RetryFreezeAction::canRetry($release) && $user->can('retry', $release),
                'blocked' => in_array($state, ['not_released', 'withdrawn'], true) ? $blocked : null,
                'can_release' => in_array($state, ['not_released', 'withdrawn'], true) && $blocked === null,
                'can_withdraw' => $release !== null && $state !== 'withdrawn' && $release->status !== 'failed' && $user->can('withdraw', $release),
            ];
        }

        return $rows;
    }
}
