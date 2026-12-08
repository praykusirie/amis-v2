<?php

namespace App\Modules\Core\Factories;

use App\Models\User;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\StudentLeaveRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StudentLeaveRequest>
 */
class StudentLeaveRequestFactory extends Factory
{
    protected $model = StudentLeaveRequest::class;

    public function definition(): array
    {
        return [
            'student_id' => Student::factory(),
            'class_id' => SchoolClass::factory(),
            'requested_by' => User::factory(),
            'leave_date' => now()->addDays(7)->format('Y-m-d'),
            'reason' => fake()->sentence(),
            'status' => 'pending',
            'reviewed_by' => null,
            'review_note' => null,
            'reviewed_at' => null,
        ];
    }

    public function approved(): static
    {
        return $this->state([
            'status' => 'approved',
            'reviewed_by' => User::factory(),
            'review_note' => 'Approved.',
            'reviewed_at' => now(),
        ]);
    }

    public function rejected(): static
    {
        return $this->state([
            'status' => 'rejected',
            'reviewed_by' => User::factory(),
            'review_note' => 'Please provide more information.',
            'reviewed_at' => now(),
        ]);
    }
}
