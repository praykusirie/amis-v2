<?php

namespace App\Modules\Assessment\Factories;

use App\Modules\Assessment\Models\SchemeSkillCategory;
use App\Modules\Assessment\Models\SchemeVersion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SchemeSkillCategory>
 */
class SchemeSkillCategoryFactory extends Factory
{
    protected $model = SchemeSkillCategory::class;

    public function definition(): array
    {
        return [
            'scheme_version_id' => SchemeVersion::factory(),
            'name' => fake()->unique()->words(2, true),
            'sort' => 1,
        ];
    }
}
