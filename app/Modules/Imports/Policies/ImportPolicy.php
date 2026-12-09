<?php

namespace App\Modules\Imports\Policies;

use App\Models\User;
use App\Modules\Imports\Models\Import;

class ImportPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('students.add') || $user->hasRole(['admin', 'super_admin']);
    }

    public function view(User $user, Import $import): bool
    {
        if ($user->hasRole(['admin', 'super_admin'])) {
            return true;
        }

        return $import->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return $user->can('students.add') && $user->can('guardians.manage');
    }

    public function cancel(User $user, Import $import): bool
    {
        return $this->view($user, $import);
    }
}
