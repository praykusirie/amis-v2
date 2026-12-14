<?php

namespace App\Modules\Identity\Policies;

use App\Models\User;

class UserPolicy
{
    /** Only admins and super_admin may change these accounts. */
    private const PROTECTED_FROM_LEADERS = [
        'super_admin', 'admin',
        'head_of_primary', 'head_of_secondary',
        'deputy_lower_secondary', 'deputy_upper_secondary',
    ];

    /** Assign or remove $role on $target. super_admin is bypassed by Gate::before. */
    public function changeRole(User $user, User $target, string $role): bool
    {
        // Nobody changes their own roles. super_admin never reaches this method (Gate::before).
        if ($user->id === $target->id) {
            return false;
        }

        if ($user->hasRole('admin') && $user->can('staff.manage')) {
            return true;
        }

        return $user->can('staff.roles.assign_limited')
            && in_array($role, config('permissions_catalog.limited_assignable_roles'), true)
            && ! $target->hasAnyRole(self::PROTECTED_FROM_LEADERS)
            && $this->sectionsWithin($target, $user);
    }

    /** Grant, revoke or reset the per-person permissions of $target. */
    public function managePermissions(User $user, User $target): bool
    {
        if ($target->hasAnyRole(self::PROTECTED_FROM_LEADERS) && ! $user->hasAnyRole(['super_admin', 'admin'])) {
            return false;
        }

        if ($target->hasRole('super_admin') && ! $user->hasRole('super_admin')) {
            return false;
        }

        return $user->id !== $target->id && $user->can('permissions.user.manage');
    }

    public function viewLimitedAny(User $user): bool
    {
        return $user->can('staff.roles.assign_limited');
    }

    /** Reduced, read-only staff view for section leaders. */
    public function viewLimited(User $user, User $target): bool
    {
        return $user->can('staff.roles.assign_limited')
            && ! $target->hasRole('super_admin')
            && $target->sections()->whereIn('sections.id', $user->sections()->pluck('sections.id'))->exists();
    }

    /** Non-empty and every one of the target's sections is also the actor's. */
    private function sectionsWithin(User $target, User $actor): bool
    {
        $targetSections = $target->sections()->pluck('sections.id');

        return $targetSections->isNotEmpty()
            && $targetSections->diff($actor->sections()->pluck('sections.id'))->isEmpty();
    }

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

        // A per-person staff.manage must not become an account takeover (email change, then password reset).
        if ($user->id !== $target->id
            && $target->hasAnyRole(self::PROTECTED_FROM_LEADERS)
            && ! $user->hasAnyRole(['super_admin', 'admin'])) {
            return false;
        }

        return $user->can('staff.manage');
    }

    /** Whoever changes an account's email can reset its password, so only admins may change another's. */
    public function changeEmail(User $user, User $target): bool
    {
        return $this->update($user, $target)
            && ($user->id === $target->id || $user->hasAnyRole(['super_admin', 'admin']));
    }

    public function deactivate(User $user, User $target): bool
    {
        // super_admin is bypassed by Gate::before; this is a fallback for direct policy calls.
        if ($user->hasRole('super_admin')) {
            return true;
        }

        if (! $user->hasRole('admin') || ! $user->can('staff.manage')) {
            return false;
        }

        if ($user->id === $target->id) {
            return false;
        }

        if ($target->hasRole('super_admin')) {
            return false;
        }

        return true;
    }

    public function reactivate(User $user, User $target): bool
    {
        if ($user->hasRole('super_admin')) {
            return true;
        }

        if (! $user->hasRole('admin') || ! $user->can('staff.manage')) {
            return false;
        }

        if ($target->hasRole('super_admin')) {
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
