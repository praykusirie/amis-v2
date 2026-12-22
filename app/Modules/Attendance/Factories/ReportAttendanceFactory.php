<?php

namespace App\Modules\Attendance\Factories;

use App\Modules\Attendance\Models\ReportAttendance;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Term;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReportAttendance>
 */
class ReportAttendanceFactory extends Factory
{
    protected $model = ReportAttendance::class;

    public function definition(): array
    {
        return [
            'student_id' => Student::factory(),
            'term_id' => Term::factory(),
            'days_of_school' => 60,
            'days_absent' => 2,
            'days_of_school_source' => 'auto',
            'days_absent_source' => 'auto',
            'updated_by' => null,
        ];
    }

    /** A held v1 total: the source says so and a field may be blank. */
    public function legacy(?int $school = 60, ?int $absent = 2): static
    {
        return $this->state(['days_of_school' => $school, 'days_absent' => $absent, 'days_of_school_source' => 'legacy', 'days_absent_source' => 'legacy']);
    }
}
