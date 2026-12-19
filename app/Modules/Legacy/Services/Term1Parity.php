<?php

namespace App\Modules\Legacy\Services;

use App\Modules\Assessment\Services\CalculationService;
use App\Modules\Legacy\Steps\V1Term1MarksStep;
use App\Modules\Legacy\Support\IdMap;
use App\Modules\Legacy\Support\ImportContext;
use App\Modules\Legacy\Support\MarkValue;
use App\Modules\Legacy\Support\PrimarySheetFormula;
use App\Modules\Legacy\Support\ReviewFlow;
use App\Modules\Legacy\Support\Term1Scope;

/**
 * [13c R21, R22] Parity: what v2 computes for every imported student against what the source printed.
 * Reads only. It must run before any snapshot exists for the term, because CalculationService reads a snapshot first.
 * A difference is never overwritten; it waits for the owner's decision.
 */
final class Term1Parity
{
    public function __construct(private ImportContext $c, private Term1Scope $scope) {}

    /**
     * @return array{compared: int, equal: int, diff: list<array{student: int, subject: int|null, ref: string, reason: string, flags: string}>, students: array<int, int>}
     *                                                                                                                                                                     students: compared student id => level term id
     */
    public function compute(): array
    {
        return $this->c->source === 'v1' ? $this->v1() : $this->primary();
    }

    /**
     * The review rows of the parity file, built from the comparison only (never from what the freeze writes).
     *
     * @param  array{compared: int, equal: int, diff: list<array{student: int, subject: int|null, ref: string, reason: string, flags: string}>, students: array<int, int>}  $res
     * @return list<array<string, string>>
     */
    public static function plan(array $res, string $source): array
    {
        $plan = [];
        $withDiff = [];
        foreach ($res['diff'] as $d) {
            $withDiff[$d['student']] = true;
            $plan[] = ReviewFlow::row('paritydiff', $d['ref'], $d['reason'], '', '', '', $d['flags']);
        }
        $plan[] = ReviewFlow::row('freeze', "freeze-term-1-{$source}", 'students compared '.count($res['students']).'; with a difference '.count($withDiff));

        return $plan;
    }

    /** @return array{compared: int, equal: int, diff: list<array<string, mixed>>, students: array<int, int>} */
    private function v1(): array
    {
        $map = new IdMap('v1');
        $rows = new V1Term1Rows($this->c, $this->scope, $map);
        $pl = new Term1Placement($this->scope);
        $candidates = [];
        $rows->eachChunk([], [], function (array $batch) use ($pl, $map, &$candidates): void {
            $pl->load(array_values(array_filter(array_column($batch, 'student'))));
            foreach ($batch as $b) {
                $subject = V1Term1MarksStep::subjectId($pl, $map, $b['student'], $b['v1subject']);
                if ($b['student'] !== null && $subject !== null) {
                    $candidates[$b['student']][$subject][] = ['final' => $b['row']->final_percentage, 'letter' => $b['row']->letter_grade, 'ref' => $b['ref']];
                }
            }
        }, true);

        $calc = app(CalculationService::class);
        $compared = 0;
        $equal = 0;
        $diff = [];
        $students = [];
        $byLt = [];
        foreach (array_keys($candidates) as $student) {
            $byLt[$pl->placement($student)['lt'] ?? 0][] = $student;
        }
        foreach ($byLt as $lt => $ids) {
            foreach (array_chunk($ids, max(1, $this->c->chunk)) as $chunk) {
                $results = $calc->results($lt, $chunk);
                foreach ($chunk as $student) {
                    foreach ($candidates[$student] as $subject => $list) {
                        $result = $results[$student][$subject] ?? null;
                        if ($result === null) {
                            $this->c->report->count('parity', 'NOT_IMPORTED');

                            continue;
                        }
                        $compared++;
                        $students[$student] = $lt;
                        $reasons = [];
                        foreach ($list as $cand) {
                            $reasons[] = $this->v1Reason($result, $cand);
                        }
                        if (in_array(null, $reasons, true)) {
                            $equal++;
                        } else {
                            $diff[] = ['student' => $student, 'subject' => $subject, 'ref' => "pd-{$student}-{$subject}", 'reason' => (string) $reasons[0], 'flags' => ''];
                        }
                    }
                }
            }
        }

        return ['compared' => $compared, 'equal' => $equal, 'diff' => $diff, 'students' => $students];
    }

    /**
     * @param  array<string, mixed>  $result
     * @param  array<string, mixed>  $cand
     */
    private function v1Reason(array $result, array $cand): ?string
    {
        if (($result['not_calculable'] ?? false) || ($result['mixed_versions'] ?? false)) {
            return 'NOT_CALCULABLE';
        }
        if ($cand['final'] === null) {
            return 'V1_NULL';
        }
        $finalSame = MarkValue::same($result['final'] ?? null, $cand['final']);
        $letter = trim((string) $cand['letter']);
        $gradeSame = $letter === '' || strcasecmp($letter, (string) ($result['grade'] ?? '')) === 0;

        return $finalSame && $gradeSame ? null : ($finalSame ? 'GRADE' : ($gradeSame ? 'FINAL' : 'BOTH'));
    }

    /** @return array{compared: int, equal: int, diff: list<array<string, mixed>>, students: array<int, int>} */
    private function primary(): array
    {
        $sheetRows = new SheetTerm1Rows($this->c, $this->scope);
        $numeric = $sheetRows->inScope('Scores_Numeric', 'parity_rows') ?? [];
        $academic = [];
        foreach ($sheetRows->sheet->rows('Subjects') as $s) {
            if (strcasecmp(trim($s['Track'] ?? ''), 'Numeric') === 0 && strcasecmp(trim($s['SubjectType'] ?? ''), 'Academic') === 0 && strtoupper(trim($s['IsActive'] ?? '')) === 'TRUE') {
                $academic[mb_strtolower(trim($s['SubjectName'] ?? ''))] = trim($s['SubjectName']);
            }
        }
        // The Apps Script keeps the last row for a key.
        $last = [];
        foreach ($numeric as $row) {
            $last[mb_strtolower(trim($row['AdmissionNo']).'|'.trim($row['SubjectName']).'|'.trim($row['AssessmentType']))] = $row;
        }
        $marks = [];
        foreach ($last as $row) {
            $subject = mb_strtolower(trim($row['SubjectName']));
            if (isset($academic[$subject])) {
                $marks[mb_strtolower(trim($row['AdmissionNo']))][$subject][] = $row['Score'] ?? '';
            }
        }

        $pl = new Term1Placement($this->scope);
        $calc = app(CalculationService::class);
        $compared = 0;
        $equal = 0;
        $diff = [];
        $students = [];
        $ids = [];
        foreach (array_keys($marks) as $adm) {
            if (($id = $sheetRows->student($adm)) !== null) {
                $ids[$adm] = $id;
            }
        }
        foreach (array_chunk($ids, max(1, $this->c->chunk), true) as $chunk) {
            $pl->load(array_values($chunk));
            $byLt = [];
            foreach ($chunk as $adm => $student) {
                $p = $pl->placement($student);
                if ($p !== null) {
                    $byLt[$p['lt']][$adm] = $student;
                }
            }
            foreach ($byLt as $lt => $group) {
                $results = $calc->results($lt, array_values($group));
                $overalls = $calc->overalls($lt, array_values($group));
                foreach ($group as $adm => $student) {
                    $avgs = [];
                    $any = false;
                    foreach ($marks[$adm] as $subjectKey => $scores) {
                        $avg = PrimarySheetFormula::average($scores);
                        if ($avg === null) {
                            continue;
                        }
                        $avgs[] = $avg;
                        $subject = $sheetRows->subject($academic[$subjectKey]);
                        $result = $subject === null ? null : ($results[$student][$subject] ?? null);
                        if ($result === null) {
                            $this->c->report->count('parity', 'NOT_IMPORTED');

                            continue;
                        }
                        $any = true;
                        $compared++;
                        $reason = $this->primaryReason($result['final'] ?? null, $result['grade'] ?? null, $avg, $result['card_value'] ?? null);
                        if ($reason === null) {
                            $equal++;
                        } else {
                            $diff[] = ['student' => $student, 'subject' => $subject, 'ref' => "pd-{$student}-{$subject}"] + $reason;
                        }
                    }
                    if (! $any) {
                        continue;
                    }
                    $students[$student] = $lt;
                    $overall = PrimarySheetFormula::overall($avgs);
                    $compared++;
                    $reason = $this->primaryReason($overalls[$student]['final'] ?? null, $overalls[$student]['grade'] ?? null, (float) $overall, null);
                    if ($reason === null) {
                        $equal++;
                    } else {
                        $diff[] = ['student' => $student, 'subject' => null, 'ref' => "pd-{$student}-all"] + $reason;
                    }
                }
            }
        }

        return ['compared' => $compared, 'equal' => $equal, 'diff' => $diff, 'students' => $students];
    }

    /**
     * What v2 holds against what the script printed. ROUNDING_EDGE marks a gap of 0.01 or less so such rows can be decided together.
     *
     * @return array{reason: string, flags: string}|null
     */
    private function primaryReason(mixed $final, mixed $grade, float $printed, mixed $card): ?array
    {
        $finalSame = MarkValue::same($final, $printed);
        $gradeSame = strcasecmp((string) $grade, PrimarySheetFormula::grade($printed)) === 0;
        $cardSame = $card === null || (int) $card === PrimarySheetFormula::jsRound($printed);
        if ($finalSame && $gradeSame && $cardSame) {
            return null;
        }
        $edge = $final !== null && abs((float) $final - $printed) <= 0.01 + 1e-9 && ! $finalSame;

        return ['reason' => $finalSame ? ($gradeSame ? 'CARD' : 'GRADE') : ($gradeSame ? 'FINAL' : 'BOTH'), 'flags' => $edge ? 'ROUNDING_EDGE' : ''];
    }
}
