<?php

namespace App\Modules\Legacy\Services;

use App\Modules\Legacy\Support\IdMap;
use App\Modules\Legacy\Support\ImportContext;
use App\Modules\Legacy\Support\MarkValue;
use App\Modules\Legacy\Support\SubjectAlias;
use App\Modules\Legacy\Support\Term1Scope;
use Carbon\Carbon;
use Closure;

/**
 * [13c R4, R5, R12, R13, R14] The v1 assessment_scores rows of Term 1, with the year decided by the rule in the plan:
 * the label text, mapped through the v1 academic_years row, is the year; an academic_year_id that disagrees goes to review.
 */
final class V1Term1Rows
{
    public const CELLS = ['cl1' => 'cl1', 'cl2' => 'cl2', 'cl3' => 'cl3', 'midterm' => 'midterm_score', 'endterm' => 'endterm_score'];

    private const COLUMNS = ['id', 'student_id', 'subject_id', 'academic_year', 'term', 'academic_year_id', 'cl1', 'cl2', 'cl3', 'midterm_score', 'endterm_score',
        'classwork_weight', 'midterm_weight', 'endterm_weight', 'final_percentage', 'letter_grade'];

    /** @var array<int, array{0: int, 1: int}> v1 year id => start and end year */
    private array $years = [];

    /** @var list<int> */
    private array $scopeYears;

    /** @var ?array{held: array<int, true>, rows: int, students: int} */
    private ?array $alias = null;

    public function __construct(private ImportContext $c, private Term1Scope $scope, private IdMap $map)
    {
        foreach ($c->reader->all('academic_years', ['id', 'start_date', 'end_date']) as $y) {
            $this->years[(int) $y->id] = [Carbon::parse($y->start_date)->year, Carbon::parse($y->end_date)->year];
        }
        $this->scopeYears = Term1Scope::legacyIdsFor($map, 'academic_year', $scope->year->id);
    }

    /** @return array{0: 'in'|'out'|'mismatch'|'year_unknown'|'term_unnamed', 1: bool} state and whether the year came from the text only */
    public function classify(object $row): array
    {
        $number = Term1Scope::termNumber((string) $row->term);
        $parsed = Term1Scope::years((string) $row->academic_year);
        $textYear = null;
        foreach ($this->years as $id => $y) {
            if ($parsed !== null && $y === $parsed) {
                $textYear = $id;
                break;
            }
        }
        if ($textYear === null) {
            return ['year_unknown', false];
        }
        $idYear = $row->academic_year_id !== null ? (int) $row->academic_year_id : null;
        if ($idYear !== null && $idYear !== $textYear) {
            if (! in_array($textYear, $this->scopeYears, true) && ! in_array($idYear, $this->scopeYears, true)) {
                return ['out', false];
            }

            return $number === null ? ['term_unnamed', false] : ($number === 1 ? ['mismatch', false] : ['out', false]);
        }
        if (! in_array($textYear, $this->scopeYears, true)) {
            return ['out', false];
        }

        return $number === null ? ['term_unnamed', false] : ($number === 1 ? ['in', $idYear === null] : ['out', false]);
    }

    /**
     * [13c follow-up] The ICT rows of Term 1: how many rows and students, and the students (v1 ids) who have a mark under ICT and also under
     * another v1 subject that is Computer Science in v2. Their ICT rows are held, never written. Built from the source and the subject map only,
     * not from the alias map row, so the signed file stays valid before and after the alias is applied.
     *
     * @return array{held: array<int, true>, rows: int, students: int}
     */
    public function alias(): array
    {
        if ($this->alias !== null) {
            return $this->alias;
        }
        $this->alias = ['held' => [], 'rows' => 0, 'students' => 0];
        $ict = SubjectAlias::ictIds($this->c->reader);
        $target = SubjectAlias::targetId();
        if ($ict === [] || $target === null) {
            return $this->alias;
        }
        $other = [];
        foreach ($this->map->all('subject') as $legacy => $m) {
            if ($m['new_id'] === $target && preg_match('/^s(\d+)-'.SubjectAlias::SECTION.'$/', (string) $legacy, $x) === 1 && ! in_array((int) $x[1], $ict, true)) {
                $other[(int) $x[1]] = true;
            }
        }
        $seen = [];
        $this->c->reader->chunk('assessment_scores', 'id', 1000, self::COLUMNS, function ($rows) use ($ict, $other, &$seen): void {
            foreach ($rows as $row) {
                // A mismatch row can still be written after a signed `rowyear`, so it counts for the hold too.
                if (! in_array($this->classify($row)[0], ['in', 'mismatch'], true)) {
                    continue;
                }
                $subject = (int) $row->subject_id;
                $isIct = in_array($subject, $ict, true);
                if (! $isIct && ! isset($other[$subject])) {
                    continue;
                }
                $has = false;
                foreach (self::CELLS as $column) {
                    $has = $has || MarkValue::parse($row->{$column})[0] === 'ok';
                }
                if ($isIct) {
                    $this->alias['rows']++;
                }
                if ($has) {
                    $seen[(int) $row->student_id][$isIct ? 'ict' : 'cs'] = true;
                }
            }
        });
        $this->alias['students'] = count(array_filter($seen, fn ($s) => isset($s['ict'])));
        foreach ($seen as $student => $s) {
            if (isset($s['ict'], $s['cs'])) {
                $this->alias['held'][$student] = true;
            }
        }
        ksort($this->alias['held']);

        return $this->alias;
    }

    /**
     * One pass over every row: counts, rows that need a year decision, and rows that repeat a student and subject.
     *
     * @return array{mismatch: list<int>, dups: array<string, list<int>>, in: int, out: int}
     */
    public function scan(): array
    {
        $r = $this->c->report;
        $mismatch = [];
        $groups = [];
        $in = 0;
        $out = 0;
        $this->c->reader->chunk('assessment_scores', 'id', 1000, ['id', 'student_id', 'subject_id', 'academic_year', 'term', 'academic_year_id'], function ($rows) use (&$mismatch, &$groups, &$in, &$out, $r): void {
            foreach ($rows as $row) {
                [$state, $fromText] = $this->classify($row);
                $id = "as-{$row->id}";
                if ($state === 'in') {
                    $in++;
                    $r->count('rows', 'ROW_IN_SCOPE');
                    if ($fromText) {
                        $r->count('rows', 'YEAR_FROM_TEXT');
                    }
                    $groups["{$row->student_id}|{$row->subject_id}"][] = (int) $row->id;
                } elseif ($state === 'out') {
                    $out++;
                    $r->count('rows', 'OUT_OF_SCOPE');
                } elseif ($state === 'mismatch') {
                    $mismatch[] = (int) $row->id;
                    $r->count('rows', 'YEAR_MISMATCH', 1, $id);
                } else {
                    $r->count('rows', $state === 'year_unknown' ? 'YEAR_UNKNOWN' : 'TERM_UNNAMED', 1, $id);
                }
            }
        });

        return ['mismatch' => $mismatch, 'dups' => array_filter($groups, fn ($ids) => count($ids) > 1), 'in' => $in, 'out' => $out];
    }

    /**
     * Rows of Term 1 after the owner's decisions, in chunks. Without decisions (a dry run) rows that wait for one are left out and counted.
     * $forAll keeps every in-scope row, repeated or not (the optional-subject step only asks "is there a mark").
     *
     * @param  array<string, string>  $decisions  "KIND|key" => decision
     * @param  array<string, list<int>>  $dups
     * @param  Closure(list<array<string, mixed>>): void  $each
     */
    public function eachChunk(array $decisions, array $dups, Closure $each, bool $forAll = false): void
    {
        $r = $this->c->report;
        $held = $this->alias()['held'];
        $ict = $held === [] ? [] : SubjectAlias::ictIds($this->c->reader);
        $drop = [];
        if (! $forAll) {
            foreach ($dups as $ids) {
                $decision = $decisions['dupscore|dup-'.min($ids)] ?? null;
                $keep = match ($decision) {
                    'first' => min($ids), 'last' => max($ids), default => null,
                };
                foreach ($ids as $id) {
                    if ($id !== $keep) {
                        $drop[$id] = $decision === null ? 'PENDING_DECISION' : ($decision === 'skip' ? 'ROW_SKIPPED' : 'DUPLICATE_NOT_CHOSEN');
                    }
                }
            }
        }
        $this->c->reader->chunk('assessment_scores', 'id', max(1, $this->c->chunk), self::COLUMNS, function ($rows) use ($decisions, $drop, $r, $each, $forAll, $held, $ict): void {
            $batch = [];
            foreach ($rows as $row) {
                [$state] = $this->classify($row);
                $id = (int) $row->id;
                if ($state === 'mismatch' && $forAll) {
                    // Parity and the optional step look at every candidate; the year decision only matters for what is written.
                } elseif ($state === 'mismatch') {
                    $d = $decisions["rowyear|as-{$id}"] ?? null;
                    $year = match ($d) {
                        'text' => $this->textYear($row), 'id' => (int) $row->academic_year_id, default => null,
                    };
                    if ($year === null || ! in_array($year, $this->scopeYears, true)) {
                        $r->count('rows', $d === null ? 'PENDING_DECISION' : 'ROW_SKIPPED', 1, "as-{$id}");

                        continue;
                    }
                } elseif ($state !== 'in') {
                    continue;
                }
                if (isset($held[(int) $row->student_id]) && in_array((int) $row->subject_id, $ict, true)) {
                    $r->count('rows', 'ALIAS_DOUBLE_MARKS', 1, "as-{$id}");

                    continue;
                }
                if (isset($drop[$id])) {
                    $r->count('rows', $drop[$id], 1, "as-{$id}");

                    continue;
                }
                $cells = [];
                foreach (self::CELLS as $key => $column) {
                    $cells[$key] = $row->{$column};
                }
                $batch[] = ['id' => $id, 'ref' => "as-{$id}", 'student' => $this->map->newId('student', $row->student_id), 'v1subject' => (int) $row->subject_id,
                    'cells' => $cells, 'row' => $row];
            }
            if ($batch !== []) {
                $each($batch);
            }
        });
    }

    private function textYear(object $row): ?int
    {
        $parsed = Term1Scope::years((string) $row->academic_year);
        foreach ($this->years as $id => $y) {
            if ($y === $parsed) {
                return $id;
            }
        }

        return null;
    }

    /**
     * [V1:includes/grading_engine.php computeWeightedGrade, whole-number mode] The three weighted points and the final of one row of marks.
     * A part that is not there counts 0.
     *
     * @param  array<string, mixed>  $m  cl1, cl2, cl3, midterm, endterm
     * @return array{0: int, 1: int, 2: int, 3: int}
     */
    public static function rule(array $m): array
    {
        $cl = [];
        foreach (['cl1', 'cl2', 'cl3'] as $k) {
            if ($m[$k] !== null && $m[$k] !== '' && is_numeric($m[$k])) {
                $cl[] = (int) round((float) $m[$k]);
            }
        }
        $avg = $cl === [] ? null : (int) round(array_sum($cl) / count($cl));
        $cw = (int) round(($avg ?? 0) * 0.25);
        $mid = is_numeric($m['midterm'] ?? null) ? (int) round((float) $m['midterm'] * 0.25) : 0;
        $end = is_numeric($m['endterm'] ?? null) ? (int) round((float) $m['endterm'] * 0.5) : 0;

        return [$cw, $mid, $end, (int) round($cw + $mid + $end)];
    }
}
