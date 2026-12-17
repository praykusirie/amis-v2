<?php

namespace App\Modules\Assessment\Factories;

use App\Modules\Assessment\Models\RatingScale;
use App\Modules\Core\Models\Section;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RatingScale>
 */
class RatingScaleFactory extends Factory
{
    protected $model = RatingScale::class;

    public function definition(): array
    {
        return [
            'section_id' => Section::factory(),
            'name' => fake()->unique()->word(),
            'version' => 1,
        ];
    }
}
