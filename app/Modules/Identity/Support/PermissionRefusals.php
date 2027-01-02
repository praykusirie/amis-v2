<?php

namespace App\Modules\Identity\Support;

use App\Models\User;

/**
 * Why a person's permission switch is off for the viewer, in the words the screen shows. It mirrors the rules the Actions enforce
 * (GrantPermissionAction, RevokePermissionAction); a test asserts the two never disagree, so a switch is never enabled for something
 * the server will refuse, or disabled for something it would allow. The server still decides on every request.
 */
class PermissionRefusals
{
    public const PINNED = 'Only a super admin may give this permission.';

    public const SENSITIVE = 'Only an admin may give sensitive permissions.';

    public const NOT_HELD = 'You cannot give a permission you do not hold.';

    public const PARENT = 'Parent accounts use the portal and cannot be given staff roles.';

    public const SUPER_ADMIN_ONLY = 'Only a super admin account can hold this permission.';

    public const SUPER_ADMIN_TARGET = 'Permissions cannot be taken away from a super admin.';

    private const SUPER_ADMIN_HOLDS = ['trash.purge', 'sms.manage'];

    /**
     * The sentence shown instead of the panel when a leader who would otherwise manage extra permissions meets a head or deputy:
     * those accounts stay admin-only (UserPolicy::PROTECTED_FROM_LEADERS). Null for everyone else.
     */
    public static function panelNote(User $actor, User $target): ?string
    {
        if ($actor->id === $target->id || $actor->hasAnyRole(['super_admin', 'admin']) || ! $actor->can('staff.permissions.grant_below')) {
            return null;
        }

        return match (true) {
            $target->hasAnyRole(['deputy_lower_secondary', 'deputy_upper_secondary']) => "Only an admin changes a deputy's extra permissions.",
            $target->hasAnyRole(['head_of_primary', 'head_of_secondary']) => "Only an admin changes a head's extra permissions.",
            default => null,
        };
    }

    /** Why $actor may not GIVE $permission to $target, or null when they may. */
    public static function grant(User $actor, User $target, string $permission): ?string
    {
        $isSuperAdmin = $actor->hasRole('super_admin');

        if ($target->getRoleNames()->all() === ['parent']) {
            return self::PARENT;
        }

        if (in_array($permission, self::SUPER_ADMIN_HOLDS, true) && ! $target->hasRole('super_admin')) {
            return self::SUPER_ADMIN_ONLY;
        }

        if (! $isSuperAdmin && in_array($permission, config('permissions_catalog.pinned'), true)) {
            return self::PINNED;
        }

        if (! $actor->hasAnyRole(['super_admin', 'admin']) && in_array($permission, config('permissions_catalog.sensitive'), true)) {
            return self::SENSITIVE;
        }

        if (! $isSuperAdmin && ! $actor->can($permission)) {
            return self::NOT_HELD;
        }

        return null;
    }

    /** Why $actor may not TAKE AWAY $permission from $target, or null when they may. Taking away needs no holding: it only reduces. */
    public static function revoke(User $actor, User $target, string $permission): ?string
    {
        if ($target->hasRole('super_admin')) {
            return self::SUPER_ADMIN_TARGET;
        }

        if ($actor->hasRole('super_admin')) {
            return null;
        }

        if (in_array($permission, config('permissions_catalog.pinned'), true)) {
            return self::PINNED;
        }

        if (! $actor->hasRole('admin') && in_array($permission, config('permissions_catalog.sensitive'), true)) {
            return self::SENSITIVE;
        }

        return null;
    }

    /**
     * Every permission the viewer cannot give or take away, for the access panel.
     *
     * @param  iterable<string>  $permissions
     * @return array{grant: array<string, string>, revoke: array<string, string>}
     */
    public static function forPanel(User $actor, User $target, iterable $permissions): array
    {
        $grant = [];
        $revoke = [];

        foreach ($permissions as $permission) {
            if (($reason = self::grant($actor, $target, $permission)) !== null) {
                $grant[$permission] = $reason;
            }

            if (($reason = self::revoke($actor, $target, $permission)) !== null) {
                $revoke[$permission] = $reason;
            }
        }

        return ['grant' => $grant, 'revoke' => $revoke];
    }
}
