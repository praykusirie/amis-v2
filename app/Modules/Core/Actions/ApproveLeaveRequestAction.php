<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
use App\Modules\Core\Models\StudentLeaveRequest;
use App\Modules\Core\Services\AuditService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

class ApproveLeaveRequestAction
{
    public function execute(StudentLeaveRequest $leaveRequest, ?string $note, User $actor): void
    {
        Gate::forUser($actor)->authorize('approve', $leaveRequest);

        DB::transaction(function () use ($leaveRequest, $note, $actor): void {
            $locked = StudentLeaveRequest::lockForUpdate()->findOrFail($leaveRequest->id);

            if ($locked->status !== 'pending') {
                throw new InvalidArgumentException('This withdrawal request is no longer pending.');
            }

            $student = $locked->student()->lockForUpdate()->firstOrFail();

            if ($student->status === 'left') {
                throw new InvalidArgumentException('Student has already left.');
            }

            // Update the withdrawal request.
            $locked->update([
                'status' => 'approved',
                'reviewed_by' => $actor->id,
                'review_note' => $note,
                'reviewed_at' => now(),
            ]);

            // Close the active enrollment.
            $enrollment = $student->activeEnrollment;
            if ($enrollment) {
                $enrollment->update([
                    'status' => 'left',
                    'ends_on' => Carbon::parse($locked->leave_date)->format('Y-m-d'),
                ]);
            }

            // Mark the student as left.
            $student->update([
                'status' => 'left',
                'left_at' => $locked->leave_date,
                'left_reason' => $locked->reason,
            ]);

            AuditService::log($actor, 'leave_request.approved', 'student', $student->id, null, [
                'leave_request_id' => $locked->id,
            ]);
        });
    }
}
