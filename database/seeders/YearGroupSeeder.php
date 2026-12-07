<?php

namespace Database\Seeders;

use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\YearGroup;
use Illuminate\Database\Seeder;

class YearGroupSeeder extends Seeder
{
    /**
     * @var array<string, array<int, array{name: string, separate_stream: bool, sort_order: int, streams: list<string|null>}>>
     */
    private const DATA = [
        'early_years' => [
            ['name' => 'Nursery',  'separate_stream' => false, 'sort_order' => 1, 'streams' => [null]],
            ['name' => 'Junior',   'separate_stream' => false, 'sort_order' => 2, 'streams' => [null]],
            ['name' => 'Senior',   'separate_stream' => true,  'sort_order' => 3, 'streams' => ['A', 'B']],
        ],
        'primary' => [
            ['name' => 'Year 1', 'separate_stream' => false, 'sort_order' => 1, 'streams' => ['A', 'B']],
            ['name' => 'Year 2', 'separate_stream' => false, 'sort_order' => 2, 'streams' => ['A', 'B']],
            ['name' => 'Year 3', 'separate_stream' => false, 'sort_order' => 3, 'streams' => ['A', 'B', 'C']],
            ['name' => 'Year 4', 'separate_stream' => false, 'sort_order' => 4, 'streams' => ['A', 'B']],
            ['name' => 'Year 5', 'separate_stream' => false, 'sort_order' => 5, 'streams' => ['A', 'B']],
            ['name' => 'Year 6', 'separate_stream' => false, 'sort_order' => 6, 'streams' => ['A', 'B']],
        ],
        'lower_secondary' => [
            ['name' => 'Year 7', 'separate_stream' => false, 'sort_order' => 1, 'streams' => ['A', 'B']],
            ['name' => 'Year 8', 'separate_stream' => false, 'sort_order' => 2, 'streams' => ['A', 'B']],
            ['name' => 'Year 9', 'separate_stream' => false, 'sort_order' => 3, 'streams' => ['A', 'B']],
        ],
        'igcse' => [
            ['name' => 'Year 10', 'separate_stream' => false, 'sort_order' => 1, 'streams' => ['A', 'B']],
            ['name' => 'Year 11', 'separate_stream' => false, 'sort_order' => 2, 'streams' => ['A', 'B']],
        ],
        'a_level' => [
            ['name' => 'Year 12', 'separate_stream' => false, 'sort_order' => 1, 'streams' => [null]],
            ['name' => 'Year 13', 'separate_stream' => false, 'sort_order' => 2, 'streams' => [null]],
        ],
    ];

    public function run(): void
    {
        foreach (self::DATA as $sectionCode => $yearGroups) {
            $section = Section::where('code', $sectionCode)->first();
            if (! $section) {
                continue;
            }

            foreach ($yearGroups as $ygData) {
                $yearGroup = YearGroup::firstOrCreate(
                    ['section_id' => $section->id, 'name' => $ygData['name']],
                    [
                        'separate_stream' => $ygData['separate_stream'],
                        'sort_order' => $ygData['sort_order'],
                        'is_active' => true,
                    ]
                );

                foreach ($ygData['streams'] as $stream) {
                    SchoolClass::firstOrCreate(
                        ['year_group_id' => $yearGroup->id, 'stream' => $stream],
                        ['is_active' => true]
                    );
                }
            }
        }
    }
}
