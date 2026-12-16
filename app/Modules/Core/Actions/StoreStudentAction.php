<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Services\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class StoreStudentAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, User $actor): Student
    {
        Gate::forUser($actor)->authorize('create', Student::class);

        $class = SchoolClass::with('yearGroup')->findOrFail((int) $data['class_id']);
        Gate::forUser($actor)->authorize('placeInClass', [Student::class, $class]);
        $year = AcademicYear::where('is_current', true)->firstOrFail();

        return DB::transaction(function () use ($data, $actor, $class, $year): Student {
            $student = Student::create([
                'admission_number' => $data['admission_number'],
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'preferred_name' => $data['preferred_name'] ?? null,
                'date_of_birth' => $data['date_of_birth'],
                'gender' => $data['gender'],
                'nationality' => $data['nationality'],
                'house' => $data['house'] ?? null,
                'status' => 'active',
            ]);

            Enrollment::create([
                'student_id' => $student->id,
                'academic_year_id' => $year->id,
                'class_id' => $class->id,
                'status' => 'active',
                'starts_on' => now()->toDateString(),
            ]);

            AuditService::log($actor, 'create', 'student', $student->id, null, $student->toArray());

            return $student;
        });
    }
}
