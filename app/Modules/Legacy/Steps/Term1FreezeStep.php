<?php

namespace App\Modules\Legacy\Steps;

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
 * The payload is the calculator's output exactly as CalculationService::computed() returns it, minus the keys frozen() adds back.
 */
class Term1FreezeStep
{
    private const ADDED_BACK = ['result_type', 'scheme_version_id', 'source', 'mixed_versions', 'not_calculable'];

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
        foreach ($ready as $lt => $students) {
            foreach (array_chunk($students, max(1, $c->chunk)) as $chunk) {
                $rows = [];
                foreach ($calc->results($lt, $chunk) as $student => $subjects) {
                    foreach ($subjects as $subject => $result) {
                        if ($result['source'] === 'snapshot') {
                            $r->count('freeze', 'SNAPSHOT_EXISTS');
                        } elseif ($result['not_calculable'] || $result['mixed_versions'] || $result['scheme_version_id'] === null) {
                            $r->count('freeze', 'FREEZE_SKIPPED_NOT_CALCULABLE', 1, "s{$student}");
                        } else {
                            $now = now();
                            $rows[] = ['student_id' => $student, 'subject_id' => $subject, 'level_term_id' => $lt, 'snapshot_version' => 1,
                                'scheme_version_id' => $result['scheme_version_id'], 'result_type' => $result['result_type'],
                                'payload' => json_encode(array_diff_key($result, array_flip(self::ADDED_BACK))), 'created_by' => null, 'created_at' => $now, 'updated_at' => $now];
                        }
                    }
                }
                if ($rows === []) {
                    continue;
                }
                DB::transaction(function () use ($c, $rows, $lt): void {
                    DB::table('result_snapshots')->insert($rows);
                    AuditService::log($c->actor, 'legacy.term1_results_frozen', 'result_snapshot', "chunk:{$c->source}", null,
                        ['count' => count($rows), 'level_term_id' => $lt, 'students' => count(array_unique(array_column($rows, 'student_id')))]);
                });
                $r->count('freeze', 'SNAPSHOT_NEW', count($rows));
            }
        }
    }
}
