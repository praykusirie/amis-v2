<?php

namespace App\Modules\Legacy\Steps;

use App\Modules\Legacy\Services\SheetTerm1Rows;
use App\Modules\Legacy\Services\Term1Placement;
use App\Modules\Legacy\Services\Term1Writer;
use App\Modules\Legacy\Support\ImportContext;
use App\Modules\Legacy\Support\Term1Scope;

/**
 * [13c R17, R18] Scores_CPA (Criterion is "Subject|Criterion name") and Scores_Skill (Competency) of Term 1 into cpa_ratings and skill_ratings.
 * A rating the sheet holds twice keeps the last, as the Apps Script did. A missing Scores_Skill tab is a line, not an error.
 */
class PrimaryTerm1RatingsStep
{
    public function run(ImportContext $c): void
    {
        $scope = new Term1Scope;
        $sheet = new SheetTerm1Rows($c, $scope);
        $writer = new Term1Writer($c, $scope, new Term1Placement($scope));

        $cpa = $sheet->inScope('Scores_CPA', 'cpa_rows');
        if ($cpa !== null) {
            $items = [];
            foreach ($cpa as $row) {
                [$subject, $name] = array_pad(explode('|', (string) ($row['Criterion'] ?? ''), 2), 2, '');
                $items["{$row['AdmissionNo']}|{$row['Criterion']}"] = ['ref' => 'r'.$row['_row'], 'student' => $sheet->student($row['AdmissionNo'] ?? ''),
                    'subject' => $sheet->subject($subject), 'name' => $name, 'rating' => $row['Rating'] ?? ''];
            }
            $c->report->count('cpa_rows', 'DUPLICATE_LAST_KEPT', count($cpa) - count($items));
            foreach (array_chunk(array_values($items), max(1, $c->chunk)) as $chunk) {
                $writer->ratings('cpa', $chunk);
            }
        }

        $skill = $sheet->inScope('Scores_Skill', 'skill_rows');
        if ($skill !== null) {
            $items = [];
            foreach ($skill as $row) {
                $items["{$row['AdmissionNo']}|{$row['Competency']}"] = ['ref' => 'r'.$row['_row'], 'student' => $sheet->student($row['AdmissionNo'] ?? ''),
                    'subject' => null, 'name' => $row['Competency'] ?? '', 'rating' => $row['Rating'] ?? ''];
            }
            $c->report->count('skill_rows', 'DUPLICATE_LAST_KEPT', count($skill) - count($items));
            foreach (array_chunk(array_values($items), max(1, $c->chunk)) as $chunk) {
                $writer->ratings('skill', $chunk);
            }
        }
    }
}
