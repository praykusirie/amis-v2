<?php

namespace App\Modules\Identity\Policies;

use App\Models\User;
use App\Modules\Identity\Services\RoleLadder;

class UserPolicy
{
    /** Only admins and super_admin may change these accounts. */
    private const PROTECTED_FROM_LEADERS = [
        'super_admin', 'admin',
        'head_of_primary', 'head_of_secondary',
        'deputy_lower_secondary', 'deputy_upper_secondary',
    ];

    /** Only super_admin touches another admin (owner decision); an admin may still act on their own account where a rule allows it. */
    private function isAnotherAdmin(User $user, User $target): bool
    {
        return $target->hasRole('admin') && $user->id !== $target->id && ! $user->hasRole('super_admin');
    }

    /**
     * Assign or remove $role on $target. The ladder decides (RoleLadder): lower rank only, own sections for heads and deputies,
     * only roles flagged "managers may assign" below admin. super_admin is bypassed by Gate::before.
     */
    public function changeRole(User $user, User $target, string $role): bool
    {
        $removing = $target->hasRole($role);

        return app(RoleLadder::class)->mayChangeRole($user, $target, $role, $removing);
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

        if ($this->isAnotherAdmin($user, $target)) {
            return false;
        }

        if ($user->id === $target->id) {
            return false;
        }

        if ($user->can('permissions.user.manage')) {
            return true;
        }

        // Heads and deputies: only people below them, inside their own sections (the Actions then limit what they may give or take).
        return $user->can('staff.permissions.grant_below') && app(RoleLadder::class)->mayManagePerson($user, $target);
    }

    /**
     * Change the sections of $target (sections decide what a person sees). Needs staff.sections.assign_below. Admin: anyone but a super_admin
     * or another admin. Heads and deputies: the ladder, so only people strictly below them whose sections are all inside their own. Never yourself.
     */
    public function changeSections(User $user, User $target): bool
    {
        if ($user->id === $target->id || ! $user->can('staff.sections.assign_below')) {
            return false;
        }

        if ($target->hasRole('super_admin') && ! $user->hasRole('super_admin')) {
            return false;
        }

        if ($this->isAnotherAdmin($user, $target)) {
            return false;
        }

        if ($user->hasAnyRole(['super_admin', 'admin'])) {
            return true;
        }

        return app(RoleLadder::class)->mayManagePerson($user, $target);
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

        if ($this->isAnotherAdmin($user, $target)) {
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

        if ($target->hasRole('super_admin') || $this->isAnotherAdmin($user, $target)) {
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

        if ($target->hasRole('super_admin') || $this->isAnotherAdmin($user, $target)) {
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

        if ($user->id === $target->id || $this->isAnotherAdmin($user, $target)) {
            return false;
        }

        return $user->hasRole('super_admin') || $user->hasRole('admin');
    }

    public function forceDelete(User $user, User $target): bool
    {
        return $user->hasRole('super_admin') && $user->id !== $target->id;
    }
}
