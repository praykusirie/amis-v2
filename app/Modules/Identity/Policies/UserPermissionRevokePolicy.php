<?php

namespace App\Modules\Identity\Policies;

use App\Models\User;
use App\Modules\Identity\Models\UserPermissionRevoke;

class UserPermissionRevokePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('management.assign_users');
    }

    public function view(User $user, UserPermissionRevoke $revoke): bool
    {
        return $user->can('management.assign_users');
    }

    public function create(User $user): bool
    {
        return $user->can('management.assign_users');
    }

    public function delete(User $user, UserPermissionRevoke $revoke): bool
    {
        return $user->can('management.assign_users');
    }
}
