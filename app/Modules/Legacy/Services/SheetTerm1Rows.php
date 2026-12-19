<?php

namespace App\Modules\Legacy\Services;

use App\Modules\Legacy\Support\IdMap;
use App\Modules\Legacy\Support\ImportContext;
use App\Modules\Legacy\Support\LegacyRefused;
use App\Modules\Legacy\Support\Term1Scope;
use App\Modules\Legacy\Support\XlsxTabs;

/** [13c R4, R15] Rows of a primary sheet tab that belong to Term 1 of the current year, and the student and subject maps the primary steps share. */
final class SheetTerm1Rows
{
    public const TYPES = ['monthly' => 'monthly', 'midterm' => 'midterm', 'endterm' => 'endterm'];

    public readonly XlsxTabs $sheet;

    /** @var array<string, int> lowercase admission number => v2 student id */
    private array $students = [];

    /** @var array<string, int> lowercase subject name => v2 subject id */
    private array $subjects = [];

    public function __construct(private ImportContext $c, private Term1Scope $scope)
    {
        $this->sheet = $c->sheet ?? throw new LegacyRefused('FILE_MISSING');
        $map = new IdMap('primary');
        foreach ($map->all('student') as $adm => $row) {
            $this->students[mb_strtolower(trim((string) $adm))] = $row['new_id'];
        }
        foreach ($map->all('subject') as $name => $row) {
            $this->subjects[mb_strtolower(trim((string) $name))] = $row['new_id'];
        }
    }

    public function student(string $admission): ?int
    {
        return $this->students[mb_strtolower(trim($admission))] ?? null;
    }

    public function subject(string $name): ?int
    {
        return $this->subjects[mb_strtolower(trim($name))] ?? null;
    }

    /**
     * Rows of one tab for Term 1 of the current year. Other years and terms are counted, a year or term nobody can read is held.
     * A missing tab is a line, not an error.
     *
     * @return list<array<string, string>>|null null when the tab is missing
     */
    public function inScope(string $tab, string $group): ?array
    {
        $r = $this->c->report;
        if (! $this->sheet->has($tab)) {
            $r->count('tabs', 'TAB_MISSING_'.strtoupper($tab));
            $r->line("tab {$tab}: MISSING");

            return null;
        }
        $out = [];
        foreach ($this->sheet->rows($tab) as $row) {
            $id = 'r'.$row['_row'];
            $year = trim($row['AcademicYear'] ?? '');
            if (Term1Scope::years($year) === null) {
                $r->count($group, 'YEAR_UNKNOWN', 1, $id);

                continue;
            }
            $number = Term1Scope::termNumber($row['Term'] ?? '');
            if (! $this->scope->matchesYearLabel($year) || ($number !== null && $number !== 1)) {
                $r->count($group, 'OUT_OF_SCOPE');

                continue;
            }
            if ($number === null) {
                $r->count($group, 'TERM_UNNAMED', 1, $id);

                continue;
            }
            $out[] = $row;
        }

        return $out;
    }
}
