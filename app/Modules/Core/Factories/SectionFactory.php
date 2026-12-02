<?php

namespace App\Modules\Core\Factories;

use App\Modules\Core\Models\Section;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Section>
 */
class SectionFactory extends Factory
{
    protected $model = Section::class;

    public function definition(): array
    {
        $name = fake()->unique()->randomElement([
            'Early Years', 'Primary', 'Lower Secondary', 'IGCSE', 'A-Level',
            'Foundation', 'Transition', 'Preparatory',
        ]);

        return [
            'code' => Str::slug($name, '_'),
            'name' => $name,
            'sort_order' => fake()->numberBetween(0, 10),
            'is_active' => true,
        ];
    }
}
