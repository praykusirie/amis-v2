<?php

namespace App\Modules\Identity\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole('super_admin') || $user->hasRole('admin');
    }

    public function view(User $user, User $target): bool
    {
        // super_admin accounts are invisible to non-super_admins.
        if ($target->hasRole('super_admin') && ! $user->hasRole('super_admin')) {
            return false;
        }

        return $user->hasRole('super_admin') || $user->hasRole('admin');
    }

    public function create(User $user): bool
    {
        return $user->hasRole('super_admin') || $user->hasRole('admin');
    }

    public function update(User $user, User $target): bool
    {
        if ($target->hasRole('super_admin') && ! $user->hasRole('super_admin')) {
            return false;
        }

        return $user->hasRole('super_admin') || $user->hasRole('admin');
    }

    public function delete(User $user, User $target): bool
    {
        if ($target->hasRole('super_admin') && ! $user->hasRole('super_admin')) {
            return false;
        }

        // Cannot self-delete.
        if ($user->id === $target->id) {
            return false;
        }

        return $user->hasRole('super_admin') || $user->hasRole('admin');
    }

    public function forceDelete(User $user, User $target): bool
    {
        return $user->hasRole('super_admin') && $user->id !== $target->id;
    }
}
