<?php

namespace App\Modules\Identity\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('staff.view');
    }

    public function view(User $user, User $target): bool
    {
        if ($target->hasRole('super_admin') && ! $user->hasRole('super_admin')) {
            return false;
        }

        return $user->can('staff.view');
    }

    public function create(User $user): bool
    {
        return $user->can('staff.manage');
    }

    public function update(User $user, User $target): bool
    {
        if ($target->hasRole('super_admin') && ! $user->hasRole('super_admin')) {
            return false;
        }

        return $user->can('staff.manage');
    }

    public function deactivate(User $user, User $target): bool
    {
        // Hard role check — not via can() — because Gate::before bypasses for super_admin.
        $actorIsSuperAdmin = $user->hasRole('super_admin');
        $actorIsAdmin = $user->hasRole('admin');

        if (! $actorIsSuperAdmin && ! $actorIsAdmin) {
            return false;
        }

        if ($user->id === $target->id) {
            return false;
        }

        if ($target->hasRole('super_admin') && ! $actorIsSuperAdmin) {
            return false;
        }

        return true;
    }

    public function reactivate(User $user, User $target): bool
    {
        $actorIsSuperAdmin = $user->hasRole('super_admin');
        $actorIsAdmin = $user->hasRole('admin');

        if (! $actorIsSuperAdmin && ! $actorIsAdmin) {
            return false;
        }

        if ($target->hasRole('super_admin') && ! $actorIsSuperAdmin) {
            return false;
        }

        return true;
    }

    public function resetTwoFactor(User $user, User $target): bool
    {
        // Only super_admin may reset 2FA for any user (R9).
        return $user->hasRole('super_admin');
    }

    public function delete(User $user, User $target): bool
    {
        if ($target->hasRole('super_admin') && ! $user->hasRole('super_admin')) {
            return false;
        }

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
