<?php

namespace App\Modules\Core\Factories;

use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Enrollment>
 */
class EnrollmentFactory extends Factory
{
    protected $model = Enrollment::class;

    public function definition(): array
    {
        return [
            'student_id' => Student::factory(),
            'academic_year_id' => AcademicYear::factory(),
            'class_id' => SchoolClass::factory(),
            'status' => 'active',
            'starts_on' => now()->startOfYear()->format('Y-m-d'),
            'ends_on' => null,
        ];
    }

    public function closed(string $status = 'transferred'): static
    {
        return $this->state([
            'status' => $status,
            'ends_on' => now()->format('Y-m-d'),
        ]);
    }
}
