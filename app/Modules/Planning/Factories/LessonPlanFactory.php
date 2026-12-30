<?php

namespace App\Modules\Planning\Factories;

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\Term;
use App\Modules\Planning\Models\LessonPlan;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<LessonPlan> */
class LessonPlanFactory extends Factory
{
    protected $model = LessonPlan::class;

    public function definition(): array
    {
        return [
            'academic_year_id' => AcademicYear::factory(),
            'term_id' => Term::factory(),
            'class_id' => SchoolClass::factory(),
            'subject_id' => Subject::factory(),
            'week_no' => 1,
            'day_no' => 0,
            'lesson_no' => 1,
            'topic' => fake()->sentence(3),
            'status' => 'draft',
            'owner_id' => User::factory(),
            'version' => 1,
        ];
    }
}
