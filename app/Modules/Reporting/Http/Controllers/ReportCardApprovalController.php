<?php

namespace App\Modules\Reporting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Assessment\Support\EntryKinds;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Term;
use App\Modules\Reporting\Actions\ApproveReportCardsAction;
use App\Modules\Reporting\Actions\PublishReportCardsAction;
use App\Modules\Reporting\Actions\ReverseReportCardsAction;
use App\Modules\Reporting\Http\Requests\ReportCardApprovalRequest;
use App\Modules\Reporting\Support\CardException;
use Illuminate\Http\RedirectResponse;
use InvalidArgumentException;

/**
 * Approve, publish, unpublish and withdraw approval for a class or its whole section. Thin: the request validates, the actions decide and the
 * policy (approveClass or approveSection) is the control. The flash holds counts only, never a name, mark or comment.
 */
class ReportCardApprovalController extends Controller
{
    public function approve(ReportCardApprovalRequest $request, ApproveReportCardsAction $action): RedirectResponse
    {
        [$class, $levelTerm] = $this->target($request);

        return $this->done($request, $class, fn () => $request->validated('scope') === 'section'
            ? $action->executeSection($request->user(), $class->yearGroup->section, $levelTerm)
            : $action->execute($request->user(), $class, $levelTerm, $request->validated('student_ids')), fn (array $r) => $this->approveText($r));
    }

    public function publish(ReportCardApprovalRequest $request, PublishReportCardsAction $action): RedirectResponse
    {
        [$class, $levelTerm] = $this->target($request);

        return $this->done($request, $class, fn () => $request->validated('scope') === 'section'
            ? $action->executeSection($request->user(), $class->yearGroup->section, $levelTerm)
            : $action->execute($request->user(), $class, $levelTerm, $request->validated('student_ids')),
            fn (array $r) => "{$r['published']} published, ".array_sum($r['skipped']).' skipped.');
    }

    public function unpublish(ReportCardApprovalRequest $request, ReverseReportCardsAction $action): RedirectResponse
    {
        return $this->reverse($request, $action, 'unpublish', 'unpublished');
    }

    public function withdraw(ReportCardApprovalRequest $request, ReverseReportCardsAction $action): RedirectResponse
    {
        return $this->reverse($request, $action, 'withdraw', 'unlocked (approval withdrawn)');
    }

    private function reverse(ReportCardApprovalRequest $request, ReverseReportCardsAction $action, string $mode, string $verb): RedirectResponse
    {
        [$class, $levelTerm] = $this->target($request);

        return $this->done($request, $class, fn () => $request->validated('scope') === 'section'
            ? $action->executeSection($request->user(), $mode, $class->yearGroup->section, $levelTerm, $request->validated('reason'))
            : $action->execute($request->user(), $mode, $class, $levelTerm, $request->validated('reason'), $request->validated('student_ids')),
            fn (array $r) => "{$r['changed']} {$verb}, {$r['skipped']} skipped.");
    }

    /** @return array{0: SchoolClass, 1: LevelTerm} */
    private function target(ReportCardApprovalRequest $request): array
    {
        $class = SchoolClass::with('yearGroup.section')->findOrFail($request->validated('class_id'));
        $term = Term::findOrFail($request->validated('term_id'));
        $levelTerm = LevelTerm::where('term_id', $term->id)->where('level', EntryKinds::level($class->yearGroup->section->code))->first();
        abort_if($levelTerm === null, 403);

        return [$class, $levelTerm];
    }

    /** @param  callable(): array<string, mixed>  $run */
    private function done(ReportCardApprovalRequest $request, SchoolClass $class, callable $run, callable $text): RedirectResponse
    {
        $back = redirect()->route('reports.cards.index', ['class_id' => $class->id, 'term_id' => $request->validated('term_id')]);

        try {
            $result = $run();
        } catch (CardException|InvalidArgumentException $e) {
            return $back->withErrors(['card' => $e->getMessage()]);
        }

        return $back->with('message', $text($result))->with('approval', $result);
    }

    /** @param  array{approved: int, remaining: int, skipped: array<string, int>}  $r */
    private function approveText(array $r): string
    {
        $text = "{$r['approved']} approved, ".array_sum($r['skipped']).' skipped.';

        return $r['remaining'] > 0 ? "{$text} {$r['remaining']} remaining: run it again." : $text;
    }
}
