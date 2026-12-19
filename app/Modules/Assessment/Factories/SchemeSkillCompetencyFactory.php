<?php

namespace App\Modules\Assessment\Factories;

use App\Modules\Assessment\Models\SchemeSkillCategory;
use App\Modules\Assessment\Models\SchemeSkillCompetency;
use App\Modules\Assessment\Models\SchemeVersion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SchemeSkillCompetency>
 */
class SchemeSkillCompetencyFactory extends Factory
{
    protected $model = SchemeSkillCompetency::class;

    public function definition(): array
    {
        $name = 'Test competency '.fake()->unique()->bothify('??##');

        return [
            'scheme_version_id' => SchemeVersion::factory(),
            'category_id' => fn (array $attributes) => SchemeSkillCategory::factory()->create(['scheme_version_id' => $attributes['scheme_version_id']])->id,
            'legacy_name' => $name,
            'report_label' => $name,
            'sort' => 1,
        ];
    }
}
