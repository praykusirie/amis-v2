<?php

namespace App\Modules\Legacy\Support;

use App\Modules\Core\Models\AcademicYear;

/**
 * Where a v1 year label stands against v2. [V1:teacher_assignments.academic_year, includes/teacher_access.php]
 * NULL and 'ALL' mean every year in v1; a label is matched by the v1 academic_years row and its map.
 * Anything else (an empty text, a label no v1 year has, a future year) is UNKNOWN and never guessed.
 */
final class V1Years
{
    /** @var array<string, int> lowercase v1 label => v2 academic year id */
    private array $byLabel = [];

    /** @var array<int, string> v2 year id => start date */
    private array $starts;

    public function __construct(LegacyReader $reader, IdMap $map, private readonly AcademicYear $current)
    {
        foreach ($reader->all('academic_years', ['id', 'year_label']) as $y) {
            $new = $map->newId('academic_year', $y->id);
            if ($new !== null) {
                $this->byLabel[mb_strtolower(trim((string) $y->year_label))] = $new;
            }
        }
        $this->starts = AcademicYear::pluck('start_date', 'id')->map(fn ($d) => (string) $d)->all();
    }

    /** @return 'NULL'|'ALL'|'CURRENT'|'PAST'|'UNKNOWN' */
    public function kind(?string $label): string
    {
        if ($label === null) {
            return 'NULL';
        }
        $k = mb_strtolower(trim($label));
        if ($k === 'all') {
            return 'ALL';
        }
        $id = $this->byLabel[$k] ?? null;
        if ($id === null) {
            return 'UNKNOWN';
        }
        if ($id === $this->current->id) {
            return 'CURRENT';
        }

        return ($this->starts[$id] ?? '9999') < (string) $this->current->start_date ? 'PAST' : 'UNKNOWN';
    }

    /** The rows a step reads: the current year, and the NULL or ALL rows that a signed YEARALL row may bring in. */
    public function inScope(?string $label): bool
    {
        return in_array($this->kind($label), ['NULL', 'ALL', 'CURRENT'], true);
    }
}
