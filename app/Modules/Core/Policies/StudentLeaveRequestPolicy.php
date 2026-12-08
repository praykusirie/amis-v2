<?php

namespace App\Modules\Core\Policies;

use App\Models\User;
use App\Modules\Core\Models\StudentLeaveRequest;

class StudentLeaveRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('students.leave.approve');
    }

    public function approve(User $user, StudentLeaveRequest $request): bool
    {
        return $user->can('students.leave.approve')
            && $request->status === 'pending';
    }

    public function reject(User $user, StudentLeaveRequest $request): bool
    {
        return $user->can('students.leave.approve')
            && $request->status === 'pending';
    }
}
