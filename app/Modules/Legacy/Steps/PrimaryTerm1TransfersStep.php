<?php

namespace App\Modules\Legacy\Steps;

use App\Modules\Core\Services\AuditService;
use App\Modules\Legacy\Services\ClassMapper;
use App\Modules\Legacy\Services\SheetTerm1Rows;
use App\Modules\Legacy\Services\Term1Placement;
use App\Modules\Legacy\Support\ImportContext;
use App\Modules\Legacy\Support\LegacyRefused;
use App\Modules\Legacy\Support\ReviewFile;
use App\Modules\Legacy\Support\ReviewFlow;
use App\Modules\Legacy\Support\Term1Scope;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * [13c R19] Student_Transfers inside Term 1 become `transferred` enrolment rows (the class the student left, ending on the move date).
 * The active row is left in the last class. Marks are keyed by student, so they follow the pupil.
 * A chain of moves that does not end in the active class waits for a signed `transfer` decision (apply or skip).
 */
class PrimaryTerm1TransfersStep
{
    public function run(ImportContext $c): void
    {
        $r = $c->report;
        $scope = new Term1Scope;
        $sheet = $c->sheet ?? throw new LegacyRefused('FILE_MISSING');
        if (! $sheet->has('Student_Transfers')) {
            $r->count('tabs', 'TAB_MISSING_STUDENT_TRANSFERS');
            $r->line('tab Student_Transfers: MISSING');

            return;
        }
        $rows = new SheetTerm1Rows($c, $scope);
        $classes = new ClassMapper;
        $pl = new Term1Placement($scope);
        $byStudent = [];
        foreach ($sheet->rows('Student_Transfers') as $row) {
            $id = 'r'.$row['_row'];
            $date = self::date($row['TransferredAt'] ?? '');
            $student = $rows->student($row['AdmissionNo'] ?? '');
            $from = $classes->resolve($row['FromClass'] ?? '');
            $to = $classes->resolve($row['ToClass'] ?? '');
            if ($date === null) {
                $r->count('transfers', 'TRANSFER_DATE_BAD', 1, $id);
            } elseif ($date->lt($scope->term->start_date) || $date->gt($scope->term->end_date)) {
                $r->count('transfers', 'OUT_OF_SCOPE');
            } elseif ($student === null) {
                $r->count('transfers', 'STUDENT_NOT_IMPORTED', 1, $id);
            } elseif ($from === null || $to === null) {
                $r->count('transfers', 'CLASS_UNKNOWN', 1, $id);
            } else {
                $byStudent[$student][] = ['id' => $id, 'row' => (int) $row['_row'], 'date' => $date->toDateString(), 'from' => $from->id, 'to' => $to->id];
            }
        }
        $pl->load(array_keys($byStudent));
        $existing = DB::table('student_enrollments')->where('academic_year_id', $scope->year->id)->where('status', 'transferred')->whereIn('student_id', array_keys($byStudent))
            ->get(['student_id', 'class_id', 'ends_on'])->mapWithKeys(fn ($e) => ["{$e->student_id}|{$e->class_id}|".substr((string) $e->ends_on, 0, 10) => true])->all();

        $ready = [];
        $plan = [];
        foreach ($byStudent as $student => $moves) {
            usort($moves, fn ($a, $b) => [$a['date'], $a['row']] <=> [$b['date'], $b['row']]);
            $p = $pl->placement($student);
            if ($p === null) {
                $r->count('transfers', 'NO_ENROLMENT', count($moves), $moves[0]['id']);

                continue;
            }
            $new = array_values(array_filter($moves, fn ($m) => ! isset($existing["{$student}|{$m['from']}|{$m['date']}"])));
            $r->count('transfers', 'TRANSFER_EXISTS', count($moves) - count($new));
            $broken = $moves[count($moves) - 1]['to'] !== $p['class'];
            for ($i = 1; $i < count($moves); $i++) {
                $broken = $broken || $moves[$i]['from'] !== $moves[$i - 1]['to'];
            }
            if ($broken) {
                $key = "tr-{$moves[0]['row']}";
                $plan[] = ReviewFlow::row('transfer', $key, 'TRANSFER_CHAIN_BROKEN: the moves do not end in the class the pupil is in now (sheet rows '.implode(',', array_column($moves, 'row')).')', (string) $moves[0]['row']);
                $r->count('transfers', 'TRANSFER_CHAIN_BROKEN', count($new), $moves[0]['id']);
            }
            if ($new === []) {
                continue;
            }
            $ready[] = ['student' => $student, 'moves' => $moves, 'new' => $new, 'key' => $broken ? "tr-{$moves[0]['row']}" : null];
        }
        $decisions = ReviewFlow::run($c, 'term1-transfers-review.csv', $plan);
        if ($c->apply) {
            ReviewFile::requireDecisions($decisions, $plan, 'transfer', ['apply', 'skip']);
        }

        $rowsOut = [];
        foreach ($ready as $x) {
            if ($x['key'] !== null && ($decisions["transfer|{$x['key']}"] ?? '') !== 'apply') {
                continue;
            }
            $previous = $scope->year->start_date->toDateString();
            foreach ($x['moves'] as $m) {
                if (in_array($m, $x['new'], true)) {
                    $rowsOut[] = ['student_id' => $x['student'], 'academic_year_id' => $scope->year->id, 'class_id' => $m['from'], 'status' => 'transferred',
                        'starts_on' => $previous, 'ends_on' => $m['date']];
                    $r->count('transfers', 'TRANSFER_NEW', 1, $m['id']);
                }
                $previous = $m['date'];
            }
        }
        if (! $c->apply || $rowsOut === []) {
            return;
        }
        foreach (array_chunk($rowsOut, max(1, $c->chunk)) as $chunk) {
            DB::transaction(function () use ($c, $chunk): void {
                $now = now();
                DB::table('student_enrollments')->insert(array_map(fn ($x) => $x + ['created_at' => $now, 'updated_at' => $now], $chunk));
                AuditService::log($c->actor, 'legacy.term1_transfers_imported', 'student_enrollment', 'chunk:primary', null, [
                    'count' => count($chunk), 'student_ids' => array_values(array_unique(array_column($chunk, 'student_id'))),
                ]);
            });
        }
    }

    /** The sheet holds a real date (read as Y-m-d) or day-first text. */
    private static function date(string $text): ?Carbon
    {
        $text = trim($text);
        foreach (['!Y-m-d' => 'Y-m-d', '!d/m/Y' => 'd/m/Y'] as $parse => $show) {
            try {
                $d = Carbon::createFromFormat($parse, substr($text, 0, 10));
            } catch (\Throwable) {
                continue;
            }
            if ($d instanceof Carbon && $d->format($show) === substr($text, 0, 10)) {
                return $d;
            }
        }

        return null;
    }
}
