<?php

namespace App\Modules\Identity\Policies;

use App\Models\User;
use App\Modules\Identity\Models\StaffProfile;

class StaffProfilePolicy
{
    public function view(User $user, StaffProfile $profile): bool
    {
        if ($profile->user_id === $user->id) {
            return true;
        }

        if ($profile->user->hasRole('super_admin') && ! $user->hasRole('super_admin')) {
            return false;
        }

        return $user->can('staff.view');
    }

    public function update(User $user, StaffProfile $profile): bool
    {
        if ($profile->user_id === $user->id) {
            return true;
        }

        if ($profile->user->hasRole('super_admin') && ! $user->hasRole('super_admin')) {
            return false;
        }

        return $user->can('staff.manage');
    }

    public function updatePhoto(User $user, StaffProfile $profile): bool
    {
        if ($profile->user_id === $user->id) {
            return true;
        }

        if ($profile->user->hasRole('super_admin') && ! $user->hasRole('super_admin')) {
            return false;
        }

        return $user->can('staff.manage');
    }
}
