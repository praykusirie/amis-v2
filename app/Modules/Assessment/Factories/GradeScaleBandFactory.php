<?php

namespace App\Modules\Assessment\Factories;

use App\Modules\Assessment\Models\GradeScale;
use App\Modules\Assessment\Models\GradeScaleBand;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GradeScaleBand>
 */
class GradeScaleBandFactory extends Factory
{
    protected $model = GradeScaleBand::class;

    public function definition(): array
    {
        return [
            'grade_scale_id' => GradeScale::factory(),
            'label' => fake()->unique()->lexify('??'),
            'min_score' => fake()->unique()->numberBetween(0, 100),
        ];
    }
}
