<?php

namespace App\Modules\Legacy\Steps;

use App\Modules\Legacy\Services\Term1Parity;
use App\Modules\Legacy\Support\ImportContext;
use App\Modules\Legacy\Support\ReviewFlow;
use App\Modules\Legacy\Support\Term1Scope;

/**
 * [13c R21, R22] Read-only. Counts compared, equal and different (ids only) and writes the parity review file the freeze step needs signed.
 * --apply changes nothing here.
 */
class Term1ParityStep
{
    public function run(ImportContext $c): void
    {
        $r = $c->report;
        $res = (new Term1Parity($c, new Term1Scope))->compute();
        $r->count('parity', 'COMPARED', $res['compared']);
        $r->count('parity', 'EQUAL', $res['equal']);
        $r->count('parity', 'DIFFERENT', count($res['diff']));
        foreach ($res['diff'] as $d) {
            $r->count('parity_diff', $d['reason'], 1, $d['ref']);
            if ($d['flags'] !== '') {
                $r->count('parity_diff', $d['flags']);
            }
        }
        // Always a plan-only pass: the signed file is made from this dry-run file, whatever --apply says.
        $plan = new ImportContext($c->actor, false, $c->reader, $r, $c->chunk, $c->reviewDir, null, $c->sheet, false, $c->source);
        ReviewFlow::run($plan, "term1-parity-{$c->source}-review.csv", Term1Parity::plan($res, $c->source));
    }
}
