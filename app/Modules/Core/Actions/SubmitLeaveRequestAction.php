<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
use App\Modules\Core\Models\ClassStaff;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\StudentLeaveRequest;
use App\Modules\Core\Services\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

class SubmitLeaveRequestAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(Student $student, array $data, User $actor): StudentLeaveRequest
    {
        Gate::forUser($actor)->authorize('submitLeaveRequest', $student);

        return DB::transaction(function () use ($student, $data, $actor): StudentLeaveRequest {
            // Re-check state inside transaction.
            $fresh = Student::lockForUpdate()->findOrFail($student->id);

            if ($fresh->status === 'left') {
                throw new InvalidArgumentException('Student has already left.');
            }

            $pending = StudentLeaveRequest::where('student_id', $student->id)
                ->where('status', 'pending')
                ->exists();

            if ($pending) {
                throw new InvalidArgumentException('A pending withdrawal request already exists for this student.');
            }

            $enrollment = $fresh->activeEnrollment;

            if (! $enrollment) {
                throw new InvalidArgumentException('Student has no active enrollment.');
            }

            // Verify the actor has a class_staff row for this class.
            // Admin bypass: super_admin/admin pass via Gate::before, so this check only
            // runs for homeroom/assistant teachers.
            if (! $actor->hasRole(['super_admin', 'admin'])) {
                $isStaffForClass = ClassStaff::where('user_id', $actor->id)
                    ->where('class_id', $enrollment->class_id)
                    ->exists();

                if (! $isStaffForClass) {
                    throw new InvalidArgumentException('You are not assigned to this student\'s class.');
                }
            }

            $request = StudentLeaveRequest::create([
                'student_id' => $student->id,
                'class_id' => $enrollment->class_id,
                'requested_by' => $actor->id,
                'leave_date' => $data['leave_date'],
                'reason' => $data['reason'],
                'status' => 'pending',
            ]);

            AuditService::log($actor, 'leave_request.submitted', 'student', $student->id, null, [
                'leave_request_id' => $request->id,
            ]);

            return $request;
        });
    }
}
