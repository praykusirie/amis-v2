<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Services\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

class MoveStudentAction
{
    public function execute(Student $student, int $newClassId, User $actor): Enrollment
    {
        Gate::forUser($actor)->authorize('update', $student);

        $newClass = SchoolClass::findOrFail($newClassId);
        Gate::forUser($actor)->authorize('placeInClass', [Student::class, $newClass]);

        return DB::transaction(function () use ($student, $newClass, $actor): Enrollment {
            // Lock student first to prevent concurrent leave-approval from closing enrollment mid-move.
            Student::lockForUpdate()->findOrFail($student->id);

            $active = Enrollment::where('student_id', $student->id)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            if (! $active) {
                throw new InvalidArgumentException('Student has no active enrollment to move.');
            }

            if ($active->class_id === $newClass->id) {
                throw new InvalidArgumentException('Student is already in that class.');
            }

            // Close the current enrollment.
            // Decision: 'transferred' marks a within-year class change.
            $active->update(['status' => 'transferred', 'ends_on' => now()->toDateString()]);

            // Open the new enrollment.
            $newEnrollment = Enrollment::create([
                'student_id' => $student->id,
                'academic_year_id' => $active->academic_year_id,
                'class_id' => $newClass->id,
                'status' => 'active',
                'starts_on' => now()->toDateString(),
            ]);

            AuditService::log($actor, 'move', 'student', $student->id, [
                'from_class_id' => $active->class_id,
            ], [
                'to_class_id' => $newClass->id,
            ]);

            return $newEnrollment;
        });
    }
}
