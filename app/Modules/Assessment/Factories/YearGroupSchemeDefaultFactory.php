<?php

namespace App\Modules\Assessment\Factories;

use App\Modules\Assessment\Models\AssessmentScheme;
use App\Modules\Assessment\Models\YearGroupSchemeDefault;
use App\Modules\Core\Models\YearGroup;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<YearGroupSchemeDefault>
 */
class YearGroupSchemeDefaultFactory extends Factory
{
    protected $model = YearGroupSchemeDefault::class;

    public function definition(): array
    {
        return [
            'year_group_id' => YearGroup::factory(),
            'entry_kind' => 'numeric',
            'assessment_scheme_id' => AssessmentScheme::factory(),
        ];
    }
}
