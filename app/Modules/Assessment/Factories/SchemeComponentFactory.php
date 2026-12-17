<?php

namespace App\Modules\Assessment\Factories;

use App\Modules\Assessment\Models\SchemeComponent;
use App\Modules\Assessment\Models\SchemeVersion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SchemeComponent>
 */
class SchemeComponentFactory extends Factory
{
    protected $model = SchemeComponent::class;

    public function definition(): array
    {
        return [
            'scheme_version_id' => SchemeVersion::factory(),
            'key' => fake()->unique()->lexify('????'),
            'label' => fake()->word(),
            'sort' => 1,
        ];
    }
}
