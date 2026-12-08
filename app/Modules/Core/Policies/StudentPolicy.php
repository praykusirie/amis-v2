<?php

namespace App\Modules\Core\Policies;

use App\Models\User;
use App\Modules\Core\Models\Student;

class StudentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('students.view');
    }

    public function view(User $user, Student $student): bool
    {
        if (! $user->can('students.view')) {
            return false;
        }

        return $this->canSeeStudent($user, $student);
    }

    public function create(User $user): bool
    {
        return $user->can('students.add');
    }

    public function update(User $user, Student $student): bool
    {
        if (! $user->can('students.edit')) {
            return false;
        }

        return $this->canSeeStudent($user, $student);
    }

    public function updatePhoto(User $user, Student $student): bool
    {
        if (! $user->can('students.photo')) {
            return false;
        }

        return $this->canSeeStudent($user, $student);
    }

    public function submitLeaveRequest(User $user, Student $student): bool
    {
        return $user->can('students.leave.request')
            && $this->canSeeStudent($user, $student);
    }

    public function approveLeaveRequest(User $user): bool
    {
        return $user->can('students.leave.approve');
    }

    private function canSeeStudent(User $user, Student $student): bool
    {
        if ($user->hasRole(['super_admin', 'admin'])) {
            return true;
        }

        // Build the same visibility query the scope uses, but just for this one student.
        return Student::where('id', $student->id)
            ->visibleTo($user)
            ->exists();
    }
}
