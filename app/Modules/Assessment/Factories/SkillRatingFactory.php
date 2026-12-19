<?php

namespace App\Modules\Assessment\Factories;

use App\Modules\Assessment\Models\RatingScaleOption;
use App\Modules\Assessment\Models\SchemeSkillCompetency;
use App\Modules\Assessment\Models\SkillRating;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SkillRating>
 */
class SkillRatingFactory extends Factory
{
    protected $model = SkillRating::class;

    public function definition(): array
    {
        return [
            'student_id' => Student::factory(),
            'competency_id' => SchemeSkillCompetency::factory(),
            'level_term_id' => LevelTerm::factory(),
            'rating_option_id' => RatingScaleOption::factory(),
            'version' => 1,
        ];
    }
}
