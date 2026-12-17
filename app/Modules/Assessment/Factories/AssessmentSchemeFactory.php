<?php

namespace App\Modules\Assessment\Factories;

use App\Modules\Assessment\Models\AssessmentScheme;
use App\Modules\Core\Models\Section;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AssessmentScheme>
 */
class AssessmentSchemeFactory extends Factory
{
    protected $model = AssessmentScheme::class;

    public function definition(): array
    {
        return [
            'section_id' => Section::factory(),
            'name' => fake()->unique()->word(),
            'result_type' => 'weighted_components',
        ];
    }
}
