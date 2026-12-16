<?php

namespace App\Modules\Core\Policies;

use App\Models\User;
use App\Modules\Core\Models\StudentLeaveRequest;

class StudentLeaveRequestPolicy
{
    public function viewAny(User $user): bool
    {
        // The list itself is filtered by StudentLeaveRequest::scopeVisibleTo.
        return $user->can('students.leave.approve');
    }

    public function approve(User $user, StudentLeaveRequest $request): bool
    {
        return $this->canReview($user, $request);
    }

    public function reject(User $user, StudentLeaveRequest $request): bool
    {
        return $this->canReview($user, $request);
    }

    private function canReview(User $user, StudentLeaveRequest $request): bool
    {
        if (! $user->can('students.leave.approve')) {
            return false;
        }

        // School-wide in the student scope, but never reviewers, even with a per-user grant.
        if ($user->hasRole(['admission_officer', 'accountant'])) {
            return false;
        }

        $isAdmin = $user->hasRole(['super_admin', 'admin']);

        // Nobody but an admin reviews their own request.
        if (! $isAdmin && (int) $request->requested_by === (int) $user->id) {
            return false;
        }

        // Judged by the student's CURRENT scope, not the class on the request.
        return app(StudentPolicy::class)->canSeeStudent($user, $request->student);
    }
}
