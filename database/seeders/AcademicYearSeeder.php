<?php

namespace Database\Seeders;

use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\CurrentLevelTerm;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Term;
use Illuminate\Database\Seeder;

class AcademicYearSeeder extends Seeder
{
    public function run(): void
    {
        // ── 2025-2026 (previous year, not current) ────────────────────────────────
        $prev = AcademicYear::firstOrCreate(
            ['year_label' => '2025-2026'],
            ['start_date' => '2025-08-01', 'end_date' => '2026-07-31', 'is_current' => false]
        );

        $this->seedTerms($prev, [
            ['name' => 'Term 1', 'sort_order' => 1, 'start_date' => '2025-08-01', 'end_date' => '2025-12-15'],
            ['name' => 'Term 2', 'sort_order' => 2, 'start_date' => '2026-01-04', 'end_date' => '2026-03-31'],
            ['name' => 'Term 3', 'sort_order' => 3, 'start_date' => '2026-04-11', 'end_date' => '2026-07-31'],
        ]);

        // ── 2026-2027 (current year) ──────────────────────────────────────────────
        $current = AcademicYear::firstOrCreate(
            ['year_label' => '2026-2027'],
            ['start_date' => '2026-08-01', 'end_date' => '2027-07-31', 'is_current' => true]
        );

        $this->seedTerms($current, [
            ['name' => 'Term 1', 'sort_order' => 1, 'start_date' => '2026-08-01', 'end_date' => '2026-12-15'],
            ['name' => 'Term 2', 'sort_order' => 2, 'start_date' => '2027-01-04', 'end_date' => '2027-03-31'],
            ['name' => 'Term 3', 'sort_order' => 3, 'start_date' => '2027-04-11', 'end_date' => '2027-07-31'],
        ]);

        // ── Set current_level_terms to Term 1 of 2026-2027 only if no row exists ─
        $term1 = $current->terms()->where('sort_order', 1)->firstOrFail();

        foreach (['primary', 'secondary'] as $level) {
            $lt = LevelTerm::where('term_id', $term1->id)->where('level', $level)->firstOrFail();

            CurrentLevelTerm::firstOrCreate(
                ['level' => $level],
                ['level_term_id' => $lt->id]
            );
        }
    }

    /** @param array<int, array<string, mixed>> $terms */
    private function seedTerms(AcademicYear $year, array $terms): void
    {
        foreach ($terms as $data) {
            $term = Term::firstOrCreate(
                ['academic_year_id' => $year->id, 'name' => $data['name']],
                [
                    'sort_order' => $data['sort_order'],
                    'start_date' => $data['start_date'],
                    'end_date' => $data['end_date'],
                ]
            );

            LevelTerm::firstOrCreate(['term_id' => $term->id, 'level' => 'primary']);
            LevelTerm::firstOrCreate(['term_id' => $term->id, 'level' => 'secondary']);
        }
    }
}
