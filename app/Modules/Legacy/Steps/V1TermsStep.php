<?php

namespace App\Modules\Legacy\Steps;

use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Term;
use App\Modules\Legacy\Services\CurrentTermWriter;
use App\Modules\Legacy\Support\IdMap;
use App\Modules\Legacy\Support\ImportContext;
use App\Modules\Legacy\Support\LegacyRefused;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * [V1:schema academic_years, terms] Years and terms, and the current pointers.
 * The v2 label is built from the dates ("YYYY-YYYY"), never from the v1 label text.
 * A past year's terms import closed and locked. [USER 2026-12-18]
 */
class V1TermsStep
{
    public function run(ImportContext $c): void
    {
        $r = $c->report;
        $map = new IdMap('v1');
        $years = $c->reader->all('academic_years');
        $terms = $c->reader->all('terms')->groupBy('academic_year_id');
        $current = $years->firstWhere('is_current', 1) ?? $years->firstWhere('is_current', true);
        if ($current === null) {
            throw new LegacyRefused('NO_CURRENT_YEAR_IN_V1');
        }
        $currentStart = Carbon::parse($current->start_date);

        foreach ($years as $y) {
            $label = Carbon::parse($y->start_date)->year.'-'.Carbon::parse($y->end_date)->year;
            $found = preg_match('/^[0-9A-Za-z\/\- ]{1,20}$/', (string) $y->year_label) ? $y->year_label : '(unprintable)';
            $r->line("year {$y->id}: v1 label found [{$found}] -> v2 label {$label}");
            $isCurrent = (int) $y->id === (int) $current->id;
            $past = ! $isCurrent && Carbon::parse($y->end_date)->lt($currentStart);

            $year = AcademicYear::where('year_label', $label)->first();
            $r->count('years', $year ? 'YEAR_EXISTS' : 'YEAR_CREATE', 1, "year:{$y->id}");
            if ($c->apply) {
                $year ??= AcademicYear::create(['year_label' => $label, 'start_date' => $y->start_date, 'end_date' => $y->end_date, 'is_current' => false]);
                $map->put('academic_year', [['legacy_id' => $y->id, 'new_id' => $year->id, 'checksum' => IdMap::checksum([$label])]]);
            }

            foreach ($terms->get($y->id, collect()) as $t) {
                $this->term($c, $map, $year, $t, $past, $isCurrent);
            }
            if ($past) {
                $r->count('years', 'PAST_YEAR_TERMS_CLOSED', $terms->get($y->id, collect())->count());
            }
        }

        $this->current($c, $current, $terms->get($current->id, collect()));
    }

    private function term(ImportContext $c, IdMap $map, ?AcademicYear $year, object $t, bool $past, bool $isCurrent): void
    {
        $r = $c->report;
        preg_match('/(\d+)/', (string) $t->term, $m);
        $n = (int) ($m[1] ?? 0);
        if ($n < 1) {
            $r->count('terms', 'TERM_UNNAMED', 1, "term:{$t->id}");

            return;
        }
        $name = "Term {$n}";
        $term = $year ? Term::where('academic_year_id', $year->id)->where('name', $name)->first() : null;
        $r->count('terms', $term ? 'TERM_EXISTS' : 'TERM_CREATE', 1, "term:{$t->id}");
        if (! $c->apply) {
            return;
        }
        $term ??= Term::create(['academic_year_id' => $year->id, 'name' => $name, 'sort_order' => $n, 'start_date' => $t->start_date, 'end_date' => $t->end_date]);
        $map->put('term', [['legacy_id' => $t->id, 'new_id' => $term->id, 'checksum' => IdMap::checksum([$name])]]);

        foreach (['primary', 'secondary'] as $level) {
            $existing = LevelTerm::where('term_id', $term->id)->where('level', $level)->first();
            if ($existing !== null) {
                if ($past && $existing->status !== 'closed') {
                    $existing->update(['status' => 'closed', 'is_locked' => true, 'allow_edit' => false, 'unlock_until' => null]);
                    $r->count('terms', 'PAST_TERM_CLOSED', 1, "term:{$t->id}");
                }

                continue;
            }
            $state = match (true) {
                $past => ['status' => 'closed', 'is_locked' => true, 'allow_edit' => false, 'unlock_until' => null, 'results_released' => (bool) $t->results_released],
                $isCurrent && $level === 'secondary' => [
                    'status' => $t->status, 'is_locked' => (bool) $t->is_locked, 'allow_edit' => (bool) $t->allow_edit,
                    'unlock_until' => $t->unlock_until, 'results_released' => (bool) $t->results_released,
                ],
                default => [],
            };
            LevelTerm::create(['term_id' => $term->id, 'level' => $level] + $state);
        }
    }

    /** The current secondary term is the lowest open term of the current year. */
    private function current(ImportContext $c, object $currentYear, mixed $terms): void
    {
        $r = $c->report;
        $open = $terms->where('status', 'open')->sortBy('term')->values();
        if ($open->isEmpty()) {
            throw new LegacyRefused('NO_OPEN_TERM_IN_CURRENT_YEAR');
        }
        if ($open->count() > 1) {
            $r->count('current', 'MULTIPLE_OPEN_TERMS', $open->count());
        }
        preg_match('/(\d+)/', (string) $open->first()->term, $m);
        $label = Carbon::parse($currentYear->start_date)->year.'-'.Carbon::parse($currentYear->end_date)->year;
        $r->line("current: year {$label}, secondary term Term {$m[1]}".($c->apply ? ' (set)' : ' (would set)'));
        if (! $c->apply) {
            return;
        }
        $year = AcademicYear::where('year_label', $label)->firstOrFail();
        $term = Term::where('academic_year_id', $year->id)->where('name', "Term {$m[1]}")->firstOrFail();
        $lt = LevelTerm::where('term_id', $term->id)->where('level', 'secondary')->firstOrFail();
        $changed = DB::transaction(fn () => (new CurrentTermWriter)->set('secondary', $year, $lt, $c->actor));
        $r->count('current', $changed ? 'CURRENT_SET' : 'CURRENT_UNCHANGED');
    }
}
