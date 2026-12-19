<?php

namespace App\Modules\Legacy\Services;

use App\Modules\Assessment\Actions\Concerns\LocksTermLink;
use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Core\Services\AuditService;
use App\Modules\Legacy\Support\ImportContext;
use App\Modules\Legacy\Support\MarkValue;
use App\Modules\Legacy\Support\Term1Scope;
use Illuminate\Support\Facades\DB;

/**
 * [13c R6-R11, R15-R18] Writes Term 1 cells in chunks. A cell that is not there is added, one with the same value is left,
 * one with another value is held and never touched. entered_by stays empty; the first cell under a term link locks the link
 * as a first mark save does; one audit event per chunk holds counts and student id range only.
 * Query count per call does not depend on the number of items.
 */
final class Term1Writer
{
    use LocksTermLink;

    /** @var array<int, true> */
    private array $locked = [];

    public function __construct(private ImportContext $c, private Term1Scope $scope, private Term1Placement $pl) {}

    /**
     * @param  list<array{ref: string, student: ?int, subject: ?int, cells: array<string, mixed>}>  $items
     */
    public function marks(array $items): void
    {
        $r = $this->c->report;
        $this->pl->load(array_values(array_filter(array_column($items, 'student'))));
        $cells = [];
        foreach ($items as $it) {
            [$code, $link, $p] = $this->check($it['student'], $it['subject'], 'numeric', true);
            if ($code !== null) {
                $r->count('marks', $code, 1, $it['ref']);

                continue;
            }
            foreach ($it['cells'] as $key => $raw) {
                $v = MarkValue::parse($raw);
                if ($v[0] === 'blank') {
                    $r->count('marks', 'CELL_BLANK');

                    continue;
                }
                if ($v[0] === 'bad') {
                    $r->count('marks', $v[1], 1, $it['ref']);

                    continue;
                }
                $comp = $this->pl->componentId($link, (string) $key);
                if ($comp === null) {
                    $r->count('marks', 'COMPONENT_UNKNOWN', 1, $it['ref']);

                    continue;
                }
                $k = "{$it['student']}|{$it['subject']}|{$p['lt']}|{$comp}";
                if (isset($cells[$k])) {
                    $r->count('marks', 'CELL_DUPLICATE', 1, $it['ref']);

                    continue;
                }
                $cells[$k] = ['student_id' => $it['student'], 'subject_id' => $it['subject'], 'level_term_id' => $p['lt'], 'scheme_component_id' => $comp,
                    'value' => $v[1], 'status' => 'entered', 'ref' => $it['ref'], 'link' => $link];
            }
        }
        $this->commit('marks', $cells);
    }

    /**
     * Class-wide absence for one assessment, as SetAbsenceAction does it: empty cells of the report subjects become absent, a typed mark stays.
     *
     * @param  list<array{ref: string, student: ?int, type: string}>  $items
     */
    public function absences(array $items): void
    {
        $r = $this->c->report;
        $this->pl->load(array_values(array_filter(array_column($items, 'student'))));
        $wanted = [];
        foreach ($items as $it) {
            [$code, $link, $p] = $this->check($it['student'], null, 'numeric');
            if ($code !== null) {
                $r->count('absences', $code, 1, $it['ref']);

                continue;
            }
            $comp = $this->pl->componentId($link, $it['type']);
            if ($comp === null) {
                $r->count('absences', 'COMPONENT_UNKNOWN', 1, $it['ref']);

                continue;
            }
            $subjects = $this->pl->absenceSubjects($it['student'], $p, $link);
            if ($subjects === []) {
                $r->count('absences', 'ABSENCE_NO_SUBJECTS', 1, $it['ref']);

                continue;
            }
            foreach ($subjects as $s) {
                $wanted["{$it['student']}|{$s}|{$p['lt']}|{$comp}"] = ['student_id' => $it['student'], 'subject_id' => $s, 'level_term_id' => $p['lt'],
                    'scheme_component_id' => $comp, 'ref' => $it['ref'], 'link' => $link];
            }
        }
        $existing = $this->existing('numeric_scores', ['student_id', 'subject_id', 'level_term_id', 'scheme_component_id'], array_column($wanted, 'student_id'));
        $insert = [];
        $flip = [];
        $flipped = [];
        foreach ($wanted as $k => $w) {
            $row = $existing[$k] ?? null;
            if ($row === null) {
                $insert[$k] = $w + ['value' => null, 'status' => 'absent'];
                $r->count('absences', 'ABSENCE_NEW');
            } elseif ($row->status === 'not_entered') {
                $flip[] = (int) $row->id;
                $flipped[] = $w;
                $r->count('absences', 'ABSENCE_NEW');
            } elseif ($row->status === 'entered') {
                $r->count('absences', 'ABSENCE_KEPT_MARK');
            } else {
                $r->count('absences', 'ABSENCE_UNCHANGED');
            }
        }
        if (! $this->c->apply || ($insert === [] && $flip === [])) {
            return;
        }
        DB::transaction(function () use ($insert, $flip, $flipped): void {
            $this->insertRows('numeric_scores', $insert);
            if ($flip !== []) {
                DB::table('numeric_scores')->whereIn('id', $flip)->where('status', 'not_entered')
                    ->increment('version', 1, ['status' => 'absent', 'value' => null, 'updated_at' => now()]);
            }
            $this->lockAndAudit('absences', array_merge(array_values($insert), $flipped), count($insert) + count($flip));
        });
    }

    /**
     * Ratings: CPA (name = "criterion", subject given) or skill (name = competency).
     *
     * @param  list<array{ref: string, student: ?int, subject: ?int, name: string, rating: mixed}>  $items
     */
    public function ratings(string $kind, array $items): void
    {
        $r = $this->c->report;
        $group = $kind;
        $table = $kind === 'cpa' ? 'cpa_ratings' : 'skill_ratings';
        $col = $kind === 'cpa' ? 'criterion_id' : 'competency_id';
        $this->pl->load(array_values(array_filter(array_column($items, 'student'))));
        $cells = [];
        foreach ($items as $it) {
            $label = trim((string) $it['rating']);
            if ($label === '') {
                $r->count($group, 'CELL_BLANK');

                continue;
            }
            [$code, $link, $p] = $this->check($it['student'], null, $kind);
            if ($code !== null) {
                $r->count($group, $code, 1, $it['ref']);

                continue;
            }
            if ($kind === 'cpa') {
                if ($it['subject'] === null) {
                    $r->count($group, 'SUBJECT_NOT_OFFERED', 1, $it['ref']);

                    continue;
                }
                $target = $this->pl->criterionId($link, $p, $it['subject'], $it['name']);
            } else {
                $target = $this->pl->competencyId($link, $it['name']);
            }
            if ($target === null) {
                $r->count($group, $kind === 'cpa' ? 'CRITERION_UNKNOWN' : 'COMPETENCY_UNKNOWN', 1, $it['ref']);

                continue;
            }
            $option = $this->pl->optionId($link, $label);
            if ($option === null) {
                $r->count($group, 'RATING_UNKNOWN', 1, $it['ref']);

                continue;
            }
            $k = "{$it['student']}|{$target}|{$p['lt']}";
            if (isset($cells[$k])) {
                $r->count($group, 'CELL_DUPLICATE', 1, $it['ref']);

                continue;
            }
            $cells[$k] = ['student_id' => $it['student'], $col => $target, 'level_term_id' => $p['lt'], 'rating_option_id' => $option, 'ref' => $it['ref'], 'link' => $link];
        }
        $existing = $this->existing($table, ['student_id', $col, 'level_term_id'], array_column($cells, 'student_id'));
        $insert = [];
        foreach ($cells as $k => $cell) {
            $row = $existing[$k] ?? null;
            if ($row === null) {
                $insert[$k] = $cell + ['version' => 1];
                $r->count($group, 'CELL_NEW');
            } elseif ((int) $row->rating_option_id === $cell['rating_option_id']) {
                $r->count($group, 'CELL_UNCHANGED');
            } else {
                $r->count($group, 'CELL_DIFFERS', 1, $cell['ref']);
            }
        }
        if (! $this->c->apply || $insert === []) {
            return;
        }
        DB::transaction(function () use ($insert, $table, $group): void {
            $this->insertRows($table, $insert);
            $this->lockAndAudit($group, $insert, count($insert));
        });
    }

    /** @param  array<int|string, array<string, mixed>>  $cells */
    private function commit(string $group, array $cells): void
    {
        $r = $this->c->report;
        $existing = $this->existing('numeric_scores', ['student_id', 'subject_id', 'level_term_id', 'scheme_component_id'], array_column($cells, 'student_id'));
        $insert = [];
        foreach ($cells as $k => $cell) {
            $row = $existing[$k] ?? null;
            if ($row === null) {
                $insert[$k] = $cell + ['version' => 1];
                $r->count($group, 'CELL_NEW');
            } elseif ($row->status === 'entered' && MarkValue::same($row->value, $cell['value'])) {
                $r->count($group, 'CELL_UNCHANGED');
            } else {
                $r->count($group, 'MARK_DIFFERS_IN_V2', 1, $cell['ref']);
            }
        }
        if (! $this->c->apply || $insert === []) {
            return;
        }
        DB::transaction(function () use ($insert, $group): void {
            $this->insertRows('numeric_scores', $insert);
            $this->lockAndAudit($group, $insert, count($insert));
        });
    }

    /**
     * Rows already stored for these students in Term 1, from every earlier run and every other writer.
     *
     * @param  list<string>  $keyColumns
     * @param  list<int>  $students
     * @return array<int|string, object>
     */
    private function existing(string $table, array $keyColumns, array $students): array
    {
        if ($students === []) {
            return [];
        }
        $out = [];
        foreach (DB::table($table)->whereIn('student_id', array_values(array_unique($students)))->whereIn('level_term_id', array_map(fn ($l) => $l->id, $this->scope->levelTerms))->get() as $row) {
            $out[implode('|', array_map(fn ($c) => $row->{$c}, $keyColumns))] = $row;
        }

        return $out;
    }

    /** @param  array<int|string, array<string, mixed>>  $rows */
    private function insertRows(string $table, array $rows): void
    {
        $now = now();
        $payload = array_map(function (array $row) use ($now): array {
            unset($row['ref'], $row['link']);

            return $row + ['entered_by' => null, 'created_at' => $now, 'updated_at' => $now];
        }, array_values($rows));
        foreach (array_chunk($payload, 500) as $chunk) {
            DB::table($table)->insert($chunk);
        }
    }

    /**
     * The first cell under a link fixes it, exactly as the first mark save does; then one audit event for the chunk.
     *
     * @param  array<int|string, array<string, mixed>>  $cells
     */
    private function lockAndAudit(string $group, array $cells, int $count): void
    {
        foreach ($cells as $cell) {
            $this->touch($cell['link']);
        }
        $students = array_map('intval', array_column($cells, 'student_id'));
        AuditService::log($this->c->actor, "legacy.term1_{$group}_imported", 'term1', "chunk:{$this->c->source}", null, [
            'source' => $this->c->source, 'count' => $count, 'students' => count(array_unique($students)),
            'student_id_min' => $students === [] ? null : min($students), 'student_id_max' => $students === [] ? null : max($students),
        ]);
    }

    private function touch(LevelTermScheme $link): void
    {
        if (! $this->c->apply || isset($this->locked[$link->id])) {
            return;
        }
        $this->lockLink($link, $this->c->actor);
        $this->locked[$link->id] = true;
    }

    /** @return array{0: ?string, 1: ?LevelTermScheme, 2: ?array<string, mixed>} */
    private function check(?int $student, ?int $subject, string $kind, bool $needSubject = false): array
    {
        if ($student === null) {
            return ['STUDENT_NOT_IMPORTED', null, null];
        }
        $p = $this->pl->placement($student);
        if ($p === null) {
            return ['NO_ENROLMENT', null, null];
        }
        $link = $this->pl->link($p, $kind);
        if ($link === null) {
            return ['NO_TERM_LINK', null, null];
        }
        if ($needSubject && $subject === null) {
            return ['SUBJECT_NOT_OFFERED', null, null];
        }
        if ($kind === 'numeric' && $subject !== null) {
            return [$this->pl->subjectCode($student, $subject, $p, $link), $link, $p];
        }

        return [null, $link, $p];
    }
}
