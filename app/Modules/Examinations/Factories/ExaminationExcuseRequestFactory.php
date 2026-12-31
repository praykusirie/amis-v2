<?php

namespace App\Modules\Examinations\Factories;

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\Term;
use App\Modules\Examinations\Models\ExaminationExcuseRequest;
use App\Modules\Examinations\Models\ExaminationWindow;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ExaminationExcuseRequest> */
class ExaminationExcuseRequestFactory extends Factory
{
    protected $model = ExaminationExcuseRequest::class;

    public function definition(): array
    {
        return [
            'window_id' => ExaminationWindow::factory(),
            'academic_year_id' => AcademicYear::factory(),
            'term_id' => Term::factory(),
            'teacher_id' => User::factory(),
            'class_id' => SchoolClass::factory(),
            'subject_id' => Subject::factory(),
            'reason' => fake()->sentence(),
            'status' => 'pending',
        ];
    }
}
