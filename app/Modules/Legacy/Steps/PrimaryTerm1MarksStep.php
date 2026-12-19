<?php

namespace App\Modules\Legacy\Steps;

use App\Modules\Legacy\Services\ClassMapper;
use App\Modules\Legacy\Services\SheetTerm1Rows;
use App\Modules\Legacy\Services\Term1Placement;
use App\Modules\Legacy\Services\Term1Writer;
use App\Modules\Legacy\Support\ImportContext;
use App\Modules\Legacy\Support\ReviewFile;
use App\Modules\Legacy\Support\ReviewFlow;
use App\Modules\Legacy\Support\Term1Scope;

/**
 * [13c R14-R16, R26] Primary Scores_Numeric of Term 1 into numeric_scores, then Report_Absences as absent cells.
 * The sheet keys a mark by student, subject and assessment (ClassName is not a key: marks follow the student).
 * Two rows for one key: the same value merges; different values need a signed dupscore decision (the Apps Script printed the last).
 */
class PrimaryTerm1MarksStep
{
    public function run(ImportContext $c): void
    {
        $r = $c->report;
        $scope = new Term1Scope;
        $sheet = new SheetTerm1Rows($c, $scope);
        $numeric = $sheet->inScope('Scores_Numeric', 'rows');
        if ($numeric === null) {
            return;
        }
        $absences = $sheet->inScope('Report_Absences', 'absences_rows') ?? [];
        $remarks = $sheet->inScope('Report_Remarks', 'remarks_rows') ?? [];
        $r->count('held', 'REMARKS_HELD', count($remarks));

        $groups = [];
        foreach ($numeric as $row) {
            $groups[mb_strtolower(trim($row['AdmissionNo'] ?? '').'|'.trim($row['SubjectName'] ?? '').'|'.trim($row['AssessmentType'] ?? ''))][] = $row;
        }
        $plan = [ReviewFlow::row('scope', 'year-'.$scope->year->start_date->year.'-'.$scope->year->end_date->year.'-term-1',
            "v2 year {$scope->year->id} term {$scope->term->id}; sheet mark rows in scope ".count($numeric).'; absence rows '.count($absences))];
        $dups = [];
        foreach ($groups as $key => $rows) {
            if (count($rows) > 1 && count(array_unique(array_map(fn ($x) => trim($x['Score'] ?? ''), $rows))) > 1) {
                $first = (int) $rows[0]['_row'];
                $dups[$key] = $rows;
                $plan[] = ReviewFlow::row('dupscore', "dup-{$first}", 'same pupil, subject and test with different values (sheet rows '.implode(',', array_column($rows, '_row')).'); default is the last', (string) $first);
            }
        }
        $decisions = ReviewFlow::run($c, 'term1-marks-primary-review.csv', $plan);
        if ($c->apply) {
            ReviewFile::requireDecisions($decisions, $plan, 'scope', ['yes']);
            ReviewFile::requireDecisions($decisions, $plan, 'dupscore', ['first', 'last', 'skip']);
        }

        $items = [];
        foreach ($groups as $key => $rows) {
            $chosen = $rows[count($rows) - 1];
            if (isset($dups[$key])) {
                $d = $decisions['dupscore|dup-'.(int) $rows[0]['_row']] ?? null;
                $chosen = match ($d) {
                    'first' => $rows[0], 'last' => $rows[count($rows) - 1], default => null,
                };
                if ($chosen === null) {
                    $r->count('rows', $d === null ? 'PENDING_DECISION' : 'ROW_SKIPPED', count($rows), 'dup-'.(int) $rows[0]['_row']);

                    continue;
                }
            } elseif (count($rows) > 1) {
                $r->count('rows', 'DUPLICATE_SAME', count($rows) - 1);
            }
            $type = self::TYPES[mb_strtolower(trim($chosen['AssessmentType'] ?? ''))] ?? null;
            if ($type === null) {
                $r->count('marks', 'COMPONENT_UNKNOWN', 1, 'r'.$chosen['_row']);

                continue;
            }
            $items[] = ['ref' => 'r'.$chosen['_row'], 'student' => $sheet->student($chosen['AdmissionNo'] ?? ''), 'subject' => $sheet->subject($chosen['SubjectName'] ?? ''),
                'cells' => [$type => $chosen['Score'] ?? null], 'class' => $chosen['ClassName'] ?? ''];
        }

        $pl = new Term1Placement($scope);
        $writer = new Term1Writer($c, $scope, $pl);
        $classes = new ClassMapper;
        foreach (array_chunk($items, max(1, $c->chunk)) as $chunk) {
            $pl->load(array_values(array_filter(array_column($chunk, 'student'))));
            foreach ($chunk as $it) {
                $p = $it['student'] === null ? null : $pl->placement($it['student']);
                $class = $classes->resolve($it['class']);
                if ($p !== null && ($class === null || ! in_array($class->id, $p['classes'], true))) {
                    $r->count('rows', 'CLASS_DIFFERS', 1, $it['ref']);
                }
            }
            $writer->marks(array_map(fn ($it) => array_diff_key($it, ['class' => 1]), $chunk));
        }

        $abs = [];
        $seen = [];
        foreach ($absences as $row) {
            $type = self::TYPES[mb_strtolower(trim($row['AssessmentType'] ?? ''))] ?? null;
            $key = mb_strtolower(trim($row['AdmissionNo'] ?? '')).'|'.$type;
            if ($type === null) {
                $r->count('absences', 'COMPONENT_UNKNOWN', 1, 'r'.$row['_row']);
            } elseif (isset($seen[$key])) {
                $r->count('absences', 'DUPLICATE_SAME');
            } else {
                $seen[$key] = true;
                $abs[] = ['ref' => 'r'.$row['_row'], 'student' => $sheet->student($row['AdmissionNo'] ?? ''), 'type' => $type];
            }
        }
        foreach (array_chunk($abs, max(1, $c->chunk)) as $chunk) {
            $writer->absences($chunk);
        }
    }

    private const TYPES = SheetTerm1Rows::TYPES;
}
