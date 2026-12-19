<?php

namespace App\Modules\Legacy\Support;

use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Term;
use App\Modules\Legacy\Services\StudentWriter;

/**
 * [13c R4] The one scope of this task: the current academic year, Term 1, both levels.
 * Year labels are matched by their two years ("2026-27", "2026/2027" and "2026 – 2027" are the same year).
 */
final class Term1Scope
{
    public AcademicYear $year;

    public Term $term;

    /** @var array<string, LevelTerm> level => level term */
    public array $levelTerms = [];

    public function __construct()
    {
        $this->year = StudentWriter::currentYear();
        $this->term = Term::where('academic_year_id', $this->year->id)->where('name', 'Term 1')->first() ?? throw new LegacyRefused('TERM1_MISSING');
        foreach (LevelTerm::where('term_id', $this->term->id)->get() as $lt) {
            $this->levelTerms[$lt->level] = $lt;
        }
        if (count($this->levelTerms) !== 2) {
            throw new LegacyRefused('TERM1_LEVELS_MISSING');
        }
    }

    /** @return array{0: int, 1: int}|null start year and end year of a label */
    public static function years(string $label): ?array
    {
        if (preg_match('/^\s*(\d{4})\s*[-\x{2010}-\x{2015}\/]\s*(\d{2}|\d{4})\s*$/u', $label, $m) !== 1) {
            return null;
        }
        $end = strlen($m[2]) === 2 ? (int) (substr($m[1], 0, 2).$m[2]) : (int) $m[2];

        return [(int) $m[1], $end];
    }

    public function matchesYearLabel(string $label): bool
    {
        $y = self::years($label);

        return $y !== null && $y[0] === (int) $this->year->start_date->year && $y[1] === (int) $this->year->end_date->year;
    }

    /** The number in a term text ("Term 1", "1"); null when there is none. */
    public static function termNumber(string $text): ?int
    {
        return preg_match('/(\d+)/', $text, $m) === 1 ? (int) $m[1] : null;
    }

    public function levelTermId(string $level): int
    {
        return $this->levelTerms[$level]->id;
    }

    /** @return list<int> legacy ids of a source map entity that point to $newId */
    public static function legacyIdsFor(IdMap $map, string $entity, int $newId): array
    {
        $out = [];
        foreach ($map->all($entity) as $legacy => $row) {
            if ($row['new_id'] === $newId) {
                $out[] = (int) $legacy;
            }
        }

        return $out;
    }
}
