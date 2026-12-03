<?php

namespace Database\Seeders;

use App\Modules\Core\Models\Section;
use Illuminate\Database\Seeder;

class SectionSeeder extends Seeder
{
    public function run(): void
    {
        $sections = [
            ['code' => 'early_years', 'name' => 'Early Years', 'sort_order' => 1, 'is_active' => true],
            ['code' => 'primary', 'name' => 'Primary', 'sort_order' => 2, 'is_active' => true],
            ['code' => 'lower_secondary', 'name' => 'Lower Secondary', 'sort_order' => 3, 'is_active' => true],
            ['code' => 'igcse', 'name' => 'IGCSE', 'sort_order' => 4, 'is_active' => true],
            ['code' => 'a_level', 'name' => 'A-Level', 'sort_order' => 5, 'is_active' => true],
        ];

        foreach ($sections as $data) {
            Section::firstOrCreate(['code' => $data['code']], $data);
        }
    }
}
