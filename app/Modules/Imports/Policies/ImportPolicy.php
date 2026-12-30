<?php

namespace App\Modules\Imports\Policies;

use App\Models\User;
use App\Modules\Imports\Models\Import;

class ImportPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('students.add')
            || $user->can('staff.manage')
            || $user->can('teaching_load.manage')
            || $user->hasRole(['admin', 'super_admin']);
    }

    public function view(User $user, Import $import): bool
    {
        if ($import->type === 'scheme') {
            return false;
        }

        if ($user->hasRole(['admin', 'super_admin'])) {
            return true;
        }

        return $import->user_id === $user->id;
    }

    public function create(User $user, ?string $type = null): bool
    {
        return match ($type) {
            'staff' => $user->can('staff.manage'),
            'teaching_load' => $user->can('teaching_load.manage'),
            'scheme' => false,
            default => $user->can('students.add') && $user->can('guardians.manage'),
        };
    }

    public function cancel(User $user, Import $import): bool
    {
        return $this->view($user, $import);
    }
}
