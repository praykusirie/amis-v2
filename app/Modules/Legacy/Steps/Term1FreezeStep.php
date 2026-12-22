<?php

namespace App\Modules\Legacy\Steps;

use App\Modules\Assessment\Actions\WriteSnapshotsAction;
use App\Modules\Assessment\Services\CalculationService;
use App\Modules\Core\Services\AuditService;
use App\Modules\Legacy\Services\Term1Parity;
use App\Modules\Legacy\Support\ImportContext;
use App\Modules\Legacy\Support\ReviewFile;
use App\Modules\Legacy\Support\ReviewFlow;
use App\Modules\Legacy\Support\Term1Scope;
use Illuminate\Support\Facades\DB;

/**
 * [13c R23, R24] Freezes Term 1 results as version 1 snapshots, so they never recompute. Needs the signed parity file: a student whose
 * difference is not accepted, or who is not compared, is left unfrozen. A result that already has a snapshot is never touched.
 * The snapshots are written by WriteSnapshotsAction, the same writer the release job uses, so import and release make one shape.
 */
class Term1FreezeStep
{
    public function run(ImportContext $c): void
    {
        $r = $c->report;
        $scope = new Term1Scope;
        $res = (new Term1Parity($c, $scope))->compute();
        $withDiff = array_flip(array_column($res['diff'], 'student'));
        $r->count('freeze', 'STUDENTS_COMPARED', count($res['students']));
        $r->count('freeze', 'STUDENTS_WITH_DIFFERENCE', count($withDiff));
        if (! $c->apply) {
            $r->line('freeze: dry run, nothing written; sign the parity file, then apply');

            return;
        }
        $plan = Term1Parity::plan($res, $c->source);
        $decisions = ReviewFlow::run($c, "term1-parity-{$c->source}-review.csv", $plan);
        ReviewFile::requireDecisions($decisions, $plan, 'freeze', ['yes']);
        ReviewFile::requireDecisions($decisions, $plan, 'paritydiff', ['accept', 'hold']);

        $held = [];
        foreach ($res['diff'] as $d) {
            if (($decisions["paritydiff|{$d['ref']}"] ?? '') !== 'accept') {
                $held[$d['student']] = true;
            }
        }
        $ready = [];
        foreach ($res['students'] as $student => $lt) {
            if (isset($held[$student])) {
                $r->count('freeze', 'FREEZE_SKIPPED', 1, "s{$student}");

                continue;
            }
            $ready[$lt][] = $student;
        }
        $calc = app(CalculationService::class);
        $writer = app(WriteSnapshotsAction::class);
        foreach ($ready as $lt => $students) {
            foreach (array_chunk($students, max(1, $c->chunk)) as $chunk) {
                $out = DB::transaction(function () use ($calc, $writer, $c, $lt, $chunk): array {
                    $out = $writer->write($lt, $calc->results($lt, $chunk), null);
                    if ($out['written'] > 0) {
                        AuditService::log($c->actor, 'legacy.term1_results_frozen', 'result_snapshot', "chunk:{$c->source}", null,
                            ['count' => $out['written'], 'level_term_id' => $lt, 'students' => count($out['students'])]);
                    }

                    return $out;
                });
                if ($out['existing'] > 0) {
                    $r->count('freeze', 'SNAPSHOT_EXISTS', $out['existing']);
                }
                foreach ($out['skipped'] as $student) {
                    $r->count('freeze', 'FREEZE_SKIPPED_NOT_CALCULABLE', 1, "s{$student}");
                }
                if ($out['written'] > 0) {
                    $r->count('freeze', 'SNAPSHOT_NEW', $out['written']);
                }
            }
        }
    }
}
