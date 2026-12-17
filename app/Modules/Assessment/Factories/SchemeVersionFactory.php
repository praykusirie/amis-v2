<?php

namespace App\Modules\Assessment\Factories;

use App\Modules\Assessment\Models\AssessmentScheme;
use App\Modules\Assessment\Models\SchemeVersion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SchemeVersion>
 */
class SchemeVersionFactory extends Factory
{
    protected $model = SchemeVersion::class;

    public function definition(): array
    {
        return [
            'assessment_scheme_id' => AssessmentScheme::factory(),
            'version' => 1,
            'rounding_steps' => [],
            'window_rule' => 'term_open',
        ];
    }
}
