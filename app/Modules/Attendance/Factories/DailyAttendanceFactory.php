<?php

namespace App\Modules\Attendance\Factories;

use App\Modules\Attendance\Models\DailyAttendance;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Term;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DailyAttendance>
 */
class DailyAttendanceFactory extends Factory
{
    protected $model = DailyAttendance::class;

    public function definition(): array
    {
        return [
            'class_id' => SchoolClass::factory(),
            'student_id' => Student::factory(),
            'term_id' => Term::factory(),
            'attendance_date' => now()->toDateString(),
            'status' => 'present',
            'note' => null,
            'recorded_by' => null,
            'version' => 1,
        ];
    }

    public function status(string $status): static
    {
        return $this->state(['status' => $status]);
    }
}
