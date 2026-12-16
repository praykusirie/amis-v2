<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
use App\Modules\Core\Models\StudentLeaveRequest;
use App\Modules\Core\Services\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

class RejectLeaveRequestAction
{
    public function execute(StudentLeaveRequest $leaveRequest, string $note, User $actor): void
    {
        Gate::forUser($actor)->authorize('reject', $leaveRequest);

        DB::transaction(function () use ($leaveRequest, $note, $actor): void {
            $locked = StudentLeaveRequest::lockForUpdate()->findOrFail($leaveRequest->id);

            if ($locked->status !== 'pending') {
                throw new InvalidArgumentException('This withdrawal request is no longer pending.');
            }

            $locked->update([
                'status' => 'rejected',
                'reviewed_by' => $actor->id,
                'review_note' => $note,
                'reviewed_at' => now(),
            ]);

            AuditService::log($actor, 'leave_request.rejected', 'student', $locked->student_id, null, [
                'leave_request_id' => $locked->id,
                'review_note' => $note,
            ]);
        });
    }
}
