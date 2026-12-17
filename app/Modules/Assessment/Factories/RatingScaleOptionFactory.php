<?php

namespace App\Modules\Assessment\Factories;

use App\Modules\Assessment\Models\RatingScale;
use App\Modules\Assessment\Models\RatingScaleOption;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RatingScaleOption>
 */
class RatingScaleOptionFactory extends Factory
{
    protected $model = RatingScaleOption::class;

    public function definition(): array
    {
        return [
            'rating_scale_id' => RatingScale::factory(),
            'label' => fake()->unique()->word(),
            'sort' => 1,
        ];
    }
}
