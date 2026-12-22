<?php

namespace App\Modules\Legacy\Steps;

use App\Modules\Assessment\Actions\ReleaseSectionResultsAction;
use App\Modules\Assessment\Models\ResultRelease;
use App\Modules\Assessment\Support\EntryKinds;
use App\Modules\Core\Actions\CloseTermAction;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Section;
use App\Modules\Legacy\Services\SheetTerm1Rows;
use App\Modules\Legacy\Support\ImportContext;
use App\Modules\Legacy\Support\ReviewFile;
use App\Modules\Legacy\Support\ReviewFlow;
use App\Modules\Legacy\Support\Term1Scope;
use Illuminate\Support\Facades\DB;

/**
 * [13c R25, R26] Closes and releases the Term 1 level term of this source (v1: secondary, primary: primary) through the existing actions,
 * only with a signed `termstate` yes, and releases only when every Term 1 result of the level is frozen.
 * It never moves the current-term pointer. For primary it reads Reports_Queue for status counts only.
 */
class Term1StateStep
{
    /** Primary only: every Reports_Queue card of Term 1 is Sent (false when the tab is missing or empty). */
    private bool $queueAllSent = true;

    public function run(ImportContext $c): void
    {
        $r = $c->report;
        $scope = new Term1Scope;
        $level = $c->source === 'v1' ? 'secondary' : 'primary';
        $lt = $scope->levelTerms[$level];
        $unfrozen = $this->unfrozen($lt);
        $r->count('state', 'RESULTS_NOT_FROZEN', $unfrozen);
        $queue = $level === 'primary' ? $this->queue($c, $scope) : '';

        $plan = [
            ReviewFlow::row('termstate', "close-{$level}-term-1", "close the {$level} Term 1 level term (the current-term pointer is not touched)"),
            // Nothing the freeze step writes may enter this text, or the signed file would be stale after it (lesson 28).
            ReviewFlow::row('termstate', "release-{$level}-term-1", "release {$level} Term 1 results, only when every result is frozen".($queue !== '' ? "; Reports_Queue {$queue}" : '')),
        ];
        $decisions = ReviewFlow::run($c, "term1-state-{$c->source}-review.csv", $plan);
        if (! $c->apply) {
            return;
        }
        ReviewFile::requireDecisions($decisions, $plan, 'termstate', ['yes', 'no']);

        if ($decisions["termstate|close-{$level}-term-1"] === 'yes') {
            $fresh = LevelTerm::findOrFail($lt->id);
            if ($fresh->status === 'closed') {
                $r->count('state', 'ALREADY_CLOSED');
            } else {
                app(CloseTermAction::class)->execute($fresh, $c->actor);
                $r->count('state', 'TERM_CLOSED');
            }
        }
        if ($decisions["termstate|release-{$level}-term-1"] === 'yes') {
            $fresh = LevelTerm::findOrFail($lt->id);
            // The v1 term import can set the term flag without any section record, so the records decide, not the flag.
            $pending = Section::all()->filter(fn (Section $s) => EntryKinds::level($s->code) === $level
                && ! ResultRelease::where(['level_term_id' => $fresh->id, 'section_id' => $s->id])->whereNull('withdrawn_at')->exists());
            if ($pending->isEmpty()) {
                $r->count('state', 'ALREADY_RELEASED');
            } elseif ($fresh->status !== 'closed') {
                $r->count('state', 'RELEASE_REFUSED_NOT_CLOSED');
            } elseif (! $this->queueAllSent) {
                $r->count('state', 'RELEASE_REFUSED_QUEUE_NOT_SENT');
            } elseif ($this->unfrozen($lt) > 0) {
                $r->count('state', 'RELEASE_REFUSED_UNFROZEN');
            } else {
                foreach ($pending as $section) {
                    app(ReleaseSectionResultsAction::class)->execute($fresh, $section, $c->actor);
                }
                $r->count('state', 'RESULTS_RELEASED');
            }
        }
    }

    /** Student and subject pairs with a Term 1 mark and no snapshot. */
    private function unfrozen(LevelTerm $lt): int
    {
        return count(DB::table('numeric_scores as n')
            ->leftJoin('result_snapshots as s', fn ($j) => $j->on('s.student_id', '=', 'n.student_id')->on('s.subject_id', '=', 'n.subject_id')->on('s.level_term_id', '=', 'n.level_term_id'))
            ->where('n.level_term_id', $lt->id)->whereNull('s.id')->select('n.student_id', 'n.subject_id')->distinct()->get()->all());
    }

    /** Counts of Reports_Queue rows by status for Term 1; no admission number leaves this method. */
    private function queue(ImportContext $c, Term1Scope $scope): string
    {
        $rows = (new SheetTerm1Rows($c, $scope))->inScope('Reports_Queue', 'queue_rows');
        if ($rows === null) {
            $this->queueAllSent = false;

            return 'tab missing';
        }
        $n = ['sent' => 0, 'approved' => 0, 'pending' => 0, 'other' => 0];
        foreach ($rows as $row) {
            $status = mb_strtolower(trim($row['Status'] ?? ''));
            $n[match ($status) {
                'sent' => 'sent', 'approved' => 'approved', 'pending review' => 'pending', default => 'other',
            }]++;
        }
        $this->queueAllSent = $n['sent'] > 0 && $n['approved'] + $n['pending'] + $n['other'] === 0;
        foreach ($n as $k => $v) {
            $c->report->count('queue', 'QUEUE_'.strtoupper($k), $v);
        }

        return "sent {$n['sent']} approved {$n['approved']} pending {$n['pending']} other {$n['other']}";
    }
}
