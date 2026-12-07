<?php

namespace App\Modules\Core\Factories;

use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\YearGroup;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<YearGroup>
 */
class YearGroupFactory extends Factory
{
    protected $model = YearGroup::class;

    public function definition(): array
    {
        return [
            'section_id' => Section::factory(),
            'name' => fake()->unique()->randomElement([
                'Year 1', 'Year 2', 'Year 3', 'Year 4', 'Year 5',
                'Year 6', 'Year 7', 'Year 8', 'Year 9', 'Year 10',
                'Year 11', 'Year 12', 'Year 13', 'Nursery', 'Junior', 'Senior',
            ]),
            'separate_stream' => false,
            'sort_order' => fake()->numberBetween(1, 13),
            'is_active' => true,
        ];
    }
}
