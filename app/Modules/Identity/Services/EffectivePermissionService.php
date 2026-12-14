<?php

namespace App\Modules\Identity\Services;

use App\Models\User;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Single source of truth for what a user may do:
 * deactivated → nothing; super_admin → everything; else (role ∪ direct) − revokes.
 */
class EffectivePermissionService
{
    public function isRevoked(User $user, string $permission): bool
    {
        return in_array($permission, $this->revokedNames($user), true);
    }

    /** @return string[] */
    public function effectiveAbilities(User $user): array
    {
        if ($user->is_active === false) {
            return [];
        }

        if ($user->hasRole('super_admin')) {
            return Permission::pluck('name')->all();
        }

        return $user->getAllPermissions()->pluck('name')->diff($this->revokedNames($user))->values()->all();
    }

    public function allows(User $user, string $permission): bool
    {
        return in_array($permission, $this->effectiveAbilities($user), true);
    }

    /** @return array<string, string> permission => role_default|extra_grant|revoked|none */
    public function describeForUser(User $user): array
    {
        $isSuperAdmin = $user->hasRole('super_admin');
        $viaRoles = $user->getPermissionsViaRoles()->pluck('name')->flip();
        $direct = $user->permissions()->pluck('name')->flip();
        $revoked = array_flip($this->revokedNames($user));

        return Permission::orderBy('name')->pluck('name')->mapWithKeys(fn (string $name) => [$name => match (true) {
            $isSuperAdmin => 'role_default',
            isset($revoked[$name]) => 'revoked',
            isset($viaRoles[$name]) => 'role_default',
            isset($direct[$name]) => 'extra_grant',
            default => 'none',
        }])->all();
    }

    /** Fingerprint of a user's roles, direct grants and revokes, for optimistic concurrency. */
    public function userVersion(User $user): string
    {
        return $this->hash([
            $user->roles()->pluck('name')->all(),
            $user->permissions()->pluck('name')->all(),
            $this->revokedNames($user),
        ]);
    }

    public function roleVersion(Role $role): string
    {
        return $this->hash([$role->permissions()->pluck('name')->all()]);
    }

    /** Call inside a transaction, after locking the row. A null version skips the check. */
    public function assertCurrent(User|Role $record, ?string $version): void
    {
        if ($version === null) {
            return;
        }

        $current = $record instanceof User ? $this->userVersion($record) : $this->roleVersion($record);

        if (! hash_equals($current, $version)) {
            throw ValidationException::withMessages([
                'version' => 'This record changed since you opened it. Reload the page and try again.',
            ]);
        }
    }

    /** @return string[] */
    private function revokedNames(User $user): array
    {
        return $user->permissionRevokes()
            ->join('permissions', 'permissions.id', '=', 'user_permission_revokes.permission_id')
            ->pluck('permissions.name')
            ->all();
    }

    /** @param  array<int, array<int, string>>  $lists */
    private function hash(array $lists): string
    {
        foreach ($lists as &$list) {
            sort($list);
        }

        return sha1((string) json_encode($lists));
    }
}
