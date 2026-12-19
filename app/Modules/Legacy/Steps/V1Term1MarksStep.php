<?php

namespace App\Modules\Legacy\Steps;

use App\Modules\Legacy\Services\Term1Placement;
use App\Modules\Legacy\Services\Term1Writer;
use App\Modules\Legacy\Services\V1Term1Rows;
use App\Modules\Legacy\Support\IdMap;
use App\Modules\Legacy\Support\ImportContext;
use App\Modules\Legacy\Support\Reporter;
use App\Modules\Legacy\Support\ReviewFile;
use App\Modules\Legacy\Support\ReviewFlow;
use App\Modules\Legacy\Support\Term1Scope;

/**
 * [13c R4-R14] v1 assessment_scores of Term 1 of the current year into numeric_scores.
 * Review file: scope (yes), rowyear (a row whose year text and year id disagree), dupscore (the same student and subject twice).
 * v1 stores weighted points in its "weight" columns; rows whose points or final differ from the 25/25/50 rule are counted, never changed.
 */
class V1Term1MarksStep
{
    public function run(ImportContext $c): void
    {
        $r = $c->report;
        $scope = new Term1Scope;
        $map = new IdMap('v1');
        $rows = new V1Term1Rows($c, $scope, $map);
        $scan = $rows->scan();
        $this->heldTables($c, $scope);

        $plan = [ReviewFlow::row('scope', 'year-'.$scope->year->start_date->year.'-'.$scope->year->end_date->year.'-term-1',
            "v2 year {$scope->year->id} term {$scope->term->id}; v1 rows in scope {$scan['in']}; out of scope {$scan['out']}")];
        foreach ($scan['mismatch'] as $id) {
            $plan[] = ReviewFlow::row('rowyear', "as-{$id}", 'year text and year id disagree', (string) $id);
        }
        foreach ($scan['dups'] as $ids) {
            $plan[] = ReviewFlow::row('dupscore', 'dup-'.min($ids), 'same student and subject '.count($ids).' times (row ids '.implode(',', $ids).')', (string) min($ids));
        }
        $decisions = ReviewFlow::run($c, 'term1-marks-v1-review.csv', $plan);
        if ($c->apply) {
            ReviewFile::requireDecisions($decisions, $plan, 'scope', ['yes']);
            ReviewFile::requireDecisions($decisions, $plan, 'rowyear', ['text', 'id', 'skip']);
            ReviewFile::requireDecisions($decisions, $plan, 'dupscore', ['first', 'last', 'skip']);
        }

        $pl = new Term1Placement($scope);
        $writer = new Term1Writer($c, $scope, $pl);
        $rows->eachChunk($decisions, $scan['dups'], function (array $batch) use ($pl, $writer, $map, $r): void {
            $pl->load(array_values(array_filter(array_column($batch, 'student'))));
            $items = [];
            foreach ($batch as $b) {
                $items[] = ['ref' => $b['ref'], 'student' => $b['student'], 'subject' => $this->subject($pl, $map, $b['student'], $b['v1subject']), 'cells' => $b['cells']];
                $this->points($r, $b);
            }
            $writer->marks($items);
        });
    }

    /** The v2 subject of a v1 subject for this student's section; null when none was imported. */
    public static function subjectId(Term1Placement $pl, IdMap $map, ?int $student, int $v1subject): ?int
    {
        $p = $student === null ? null : $pl->placement($student);

        return $p === null ? null : $map->newId('subject', "s{$v1subject}-{$p['section']}");
    }

    private function subject(Term1Placement $pl, IdMap $map, ?int $student, int $v1subject): ?int
    {
        return self::subjectId($pl, $map, $student, $v1subject);
    }

    /** @param  array<string, mixed>  $b */
    private function points(Reporter $r, array $b): void
    {
        $row = $b['row'];
        if ($row->classwork_weight === null || $row->midterm_weight === null || $row->endterm_weight === null || $row->final_percentage === null) {
            $r->count('v1rule', 'V1_POINTS_NULL', 1, $b['ref']);

            return;
        }
        [$cw, $mid, $end, $final] = V1Term1Rows::rule($b['cells']);
        $same = (int) round((float) $row->classwork_weight) === $cw && (int) round((float) $row->midterm_weight) === $mid
            && (int) round((float) $row->endterm_weight) === $end && (int) round((float) $row->final_percentage) === $final;
        if (! $same) {
            $r->count('v1rule', 'V1_POINTS_DIFFER', 1, $b['ref']);
        }
    }

    /** [13c R26] v1 day totals and report comments have no v2 home yet: counted, nothing is written. */
    private function heldTables(ImportContext $c, Term1Scope $scope): void
    {
        $r = $c->report;
        foreach (['report_attendance' => 'DAYS_TOTALS_HELD', 'report_comments' => 'REMARKS_HELD'] as $table => $code) {
            if (! $c->reader->has($table)) {
                continue;
            }
            foreach ($c->reader->connection()->table($table)->get(['academic_year', 'term']) as $row) {
                if ($scope->matchesYearLabel((string) $row->academic_year) && Term1Scope::termNumber((string) $row->term) === 1) {
                    $r->count('held', $code);
                }
            }
        }
    }
}
