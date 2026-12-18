<?php

namespace App\Modules\Assessment\Factories;

use App\Modules\Assessment\Models\CpaRating;
use App\Modules\Assessment\Models\RatingScaleOption;
use App\Modules\Assessment\Models\SchemeCpaCriterion;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CpaRating>
 */
class CpaRatingFactory extends Factory
{
    protected $model = CpaRating::class;

    public function definition(): array
    {
        return [
            'student_id' => Student::factory(),
            'criterion_id' => SchemeCpaCriterion::factory(),
            'level_term_id' => LevelTerm::factory(),
            'rating_option_id' => RatingScaleOption::factory(),
            'version' => 1,
        ];
    }
}
