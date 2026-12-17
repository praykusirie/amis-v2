<?php

namespace App\Modules\Assessment\Factories;

use App\Modules\Assessment\Models\GradeScale;
use App\Modules\Core\Models\Section;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GradeScale>
 */
class GradeScaleFactory extends Factory
{
    protected $model = GradeScale::class;

    public function definition(): array
    {
        return [
            'section_id' => Section::factory(),
            'name' => fake()->unique()->word(),
            'version' => 1,
        ];
    }
}
