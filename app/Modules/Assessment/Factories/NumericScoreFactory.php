<?php

namespace App\Modules\Assessment\Factories;

use App\Modules\Assessment\Models\NumericScore;
use App\Modules\Assessment\Models\SchemeComponent;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Subject;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NumericScore>
 */
class NumericScoreFactory extends Factory
{
    protected $model = NumericScore::class;

    public function definition(): array
    {
        return [
            'student_id' => Student::factory(),
            'subject_id' => Subject::factory(),
            'level_term_id' => LevelTerm::factory(),
            'scheme_component_id' => SchemeComponent::factory(),
            'value' => fake()->numberBetween(0, 100),
            'status' => 'entered',
        ];
    }
}
