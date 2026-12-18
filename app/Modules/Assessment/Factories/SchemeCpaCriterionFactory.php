<?php

namespace App\Modules\Assessment\Factories;

use App\Modules\Assessment\Models\SchemeCpaCriterion;
use App\Modules\Assessment\Models\SchemeVersion;
use App\Modules\Core\Models\Subject;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SchemeCpaCriterion>
 */
class SchemeCpaCriterionFactory extends Factory
{
    protected $model = SchemeCpaCriterion::class;

    public function definition(): array
    {
        return [
            'scheme_version_id' => SchemeVersion::factory(),
            'subject_id' => Subject::factory(),
            'name' => fake()->unique()->words(2, true),
            'description' => fake()->sentence(),
            'sort' => 1,
        ];
    }
}
