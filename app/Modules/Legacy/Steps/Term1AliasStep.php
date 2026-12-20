<?php

namespace App\Modules\Legacy\Steps;

use App\Modules\Core\Services\AuditService;
use App\Modules\Legacy\Services\V1Term1Rows;
use App\Modules\Legacy\Support\IdMap;
use App\Modules\Legacy\Support\ImportContext;
use App\Modules\Legacy\Support\ReviewFile;
use App\Modules\Legacy\Support\ReviewFlow;
use App\Modules\Legacy\Support\SubjectAlias;
use App\Modules\Legacy\Support\Term1Scope;
use Illuminate\Support\Facades\DB;

/**
 * [13c follow-up] Runs BEFORE term1-optional and term1-marks. With a signed `subjalias` yes, the v1 subject ICT is mapped to the existing v2 Computer
 * Science subject of the IGCSE section, by a legacy_id_map row, so marks, optional subjects and parity all see one subject. No subject is created.
 * A student with marks under both names keeps those ICT rows held (ALIAS_DOUBLE_MARKS, v1 student ids only) until the owner decides.
 * A map row that already points elsewhere is never changed.
 */
class Term1AliasStep
{
    public function run(ImportContext $c): void
    {
        $r = $c->report;
        $ict = SubjectAlias::ictIds($c->reader);
        $target = SubjectAlias::targetId();
        if ($ict === []) {
            $r->count('alias', 'ALIAS_NO_ICT_SUBJECT');

            return;
        }
        if ($target === null) {
            $r->count('alias', 'ALIAS_TARGET_MISSING');

            return;
        }
        $map = new IdMap('v1');
        $stats = (new V1Term1Rows($c, new Term1Scope, $map))->alias();
        foreach (array_keys($stats['held']) as $student) {
            $r->count('alias', 'ALIAS_DOUBLE_MARKS', 1, "student:{$student}");
        }
        $r->count('alias', 'ALIAS_MARK_ROWS', $stats['rows']);
        if ($stats['rows'] === 0) {
            return;
        }
        $plan = [ReviewFlow::row('subjalias', SubjectAlias::KEY, 'yes', implode(',', $ict), '', '', "rows={$stats['rows']};students={$stats['students']};held=".count($stats['held']))];
        $decisions = ReviewFlow::run($c, 'term1-alias-v1-review.csv', $plan);
        if (! $c->apply) {
            return;
        }
        ReviewFile::requireDecisions($decisions, $plan, 'subjalias', ['yes', 'no']);
        if (($decisions['subjalias|'.SubjectAlias::KEY] ?? '') !== 'yes') {
            $r->count('alias', 'ALIAS_DECLINED');

            return;
        }
        $put = [];
        foreach ($ict as $id) {
            $key = SubjectAlias::legacyKey($id);
            $have = $map->newId('subject', $key);
            if ($have === $target) {
                $r->count('alias', 'ALIAS_EXISTS');
            } elseif ($have !== null) {
                $r->count('alias', 'ALIAS_MAP_DIFFERS', 1, "subject:{$id}");
            } else {
                $put[] = ['legacy_id' => $key, 'new_id' => $target, 'checksum' => IdMap::checksum(['alias', SubjectAlias::SECTION, $target])];
            }
        }
        if ($put === []) {
            return;
        }
        DB::transaction(function () use ($c, $map, $put, $target, $r): void {
            $map->put('subject', $put);
            $r->count('alias', 'ALIAS_CREATED', count($put));
            AuditService::log($c->actor, 'legacy.subject_aliased', 'subject', "subject:{$target}", null, ['count' => count($put), 'subject_id' => $target, 'source' => 'v1']);
        });
    }
}
