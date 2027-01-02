<?php

namespace App\Modules\Identity\Support;

use App\Models\User;
use App\Modules\Identity\Services\RoleLadder;

/**
 * The rules for what a role's default permission set may contain and who may change it. One copy, used when a role is
 * created, edited, or has only its permissions changed, so the three can never drift apart.
 */
final class RoleDefaultsRules
{
    /** Nobody but super_admin edits a role at or above their own level. */
    public static function assertLevel(User $actor, string $roleName): void
    {
        if ($actor->hasRole('super_admin')) {
            return;
        }

        $ladder = app(RoleLadder::class);

        if ($ladder->rankOfUser($actor) <= $ladder->rankOfRole($roleName)) {
            throw new RoleRuleViolation('This role is at or above your level, so only someone above you can change it.', 'role');
        }
    }

    /**
     * @param  string[]  $before
     * @param  string[]  $after
     */
    public static function assertPermissions(User $actor, string $roleName, array $before, array $after): void
    {
        if ($roleName === 'super_admin') {
            throw new RoleRuleViolation('The super_admin role cannot be edited.');
        }

        $added = array_diff($after, $before);
        $changed = [...$added, ...array_diff($before, $after)];
        $pinned = array_intersect($changed, config('permissions_catalog.pinned'));

        if ($pinned !== []) {
            throw new RoleRuleViolation('Pinned permissions cannot be changed on a role: '.implode(', ', $pinned).'.');
        }

        if (! $actor->hasAnyRole(['super_admin', 'admin']) && array_intersect($changed, config('permissions_catalog.sensitive')) !== []) {
            throw new RoleRuleViolation('Only an admin may change sensitive permissions on a role.');
        }

        if ($roleName !== 'admin' && array_intersect($added, config('permissions_catalog.admin_floor')) !== []) {
            throw new RoleRuleViolation('These permissions cannot be a default below admin.');
        }

        if (! $actor->hasRole('super_admin') && $roleName !== 'admin'
            && array_intersect($added, config('permissions_catalog.two_factor_when_granted')) !== []) {
            throw new RoleRuleViolation('Only super_admin may give staff-management permissions to a role other than admin.');
        }

        if ($roleName === 'parent' && $added !== []) {
            throw new RoleRuleViolation('The parent role holds no permissions.');
        }

        if (! $actor->hasRole('super_admin')) {
            foreach ($added as $permission) {
                if (! $actor->can($permission)) {
                    throw new RoleRuleViolation("You cannot add a permission you do not hold: '{$permission}'.");
                }
            }
        }
    }

    /**
     * A role that heads and deputies may hand out can never carry a permission they must not hand out.
     *
     * @param  string[]  $permissions
     */
    public static function assertFlaggable(array $permissions): void
    {
        $blocked = array_values(array_intersect($permissions, [
            ...config('permissions_catalog.pinned'),
            ...config('permissions_catalog.admin_floor'),
            ...config('permissions_catalog.sensitive'),
            ...config('permissions_catalog.two_factor_when_granted'),
        ]));

        if ($blocked !== []) {
            $list = implode(', ', array_slice($blocked, 0, 3)).(count($blocked) > 3 ? ' and '.(count($blocked) - 3).' more' : '');

            throw new RoleRuleViolation("This role holds {$list} that managers may not hand out, so it cannot be flagged.", 'managers_may_assign');
        }
    }
}
