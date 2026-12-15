<?php

namespace App\Modules\Identity\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use App\Modules\Identity\Services\EffectivePermissionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class ChangeRoleDefaultsAction
{
    /**
     * Replace the default permission set for $roleName. Needs roles.manage. Rules:
     *  - super_admin is not editable.
     *  - pinned permissions cannot be added to or removed from any role here.
     *  - the admin_floor permissions can only be added to admin; parent gets none.
     *  - a non-super_admin cannot add what they do not hold.
     *
     * @param  string[]  $permissionNames
     *
     * @throws \InvalidArgumentException
     * @throws AuthorizationException
     */
    public function execute(?User $actor, string $roleName, array $permissionNames, ?string $reason = null, ?string $version = null): void
    {
        if ($actor === null) {
            throw new \InvalidArgumentException('An actor is required to change role defaults.');
        }

        DB::transaction(function () use ($actor, $roleName, $permissionNames, $reason, $version) {
            $role = Role::where('name', $roleName)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('roles.manage');

            // Same case trap as role names: the rules below compare strings exactly.
            if ($role->name !== $roleName || array_diff($permissionNames, Permission::pluck('name')->all()) !== []) {
                throw new \InvalidArgumentException('Unknown role or permission name.');
            }
            app(EffectivePermissionService::class)->assertCurrent($role, $version);

            $before = $role->permissions()->pluck('name')->all();
            $this->assertRules($actor, $roleName, $before, $permissionNames);

            $role->syncPermissions(Permission::whereIn('name', $permissionNames)->get());

            AuditService::log(
                $actor,
                'role.permissions_changed',
                Role::class,
                $role->id,
                ['permissions' => $before],
                array_filter([
                    'permissions' => $permissionNames,
                    'role' => $roleName,
                    'actor_roles' => $actor->getRoleNames()->all(),
                    'reason' => $reason,
                ], fn ($value) => $value !== null),
            );
        });

        // After the commit, so nothing re-caches the old set.
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * @param  string[]  $before
     * @param  string[]  $after
     */
    private function assertRules(User $actor, string $roleName, array $before, array $after): void
    {
        if ($roleName === 'super_admin') {
            throw new \InvalidArgumentException('The super_admin role cannot be edited.');
        }

        $added = array_diff($after, $before);
        $changed = [...$added, ...array_diff($before, $after)];
        $pinned = array_intersect($changed, config('permissions_catalog.pinned'));

        if ($pinned !== []) {
            throw new \InvalidArgumentException('Pinned permissions cannot be changed on a role: '.implode(', ', $pinned).'.');
        }

        if (! $actor->hasAnyRole(['super_admin', 'admin']) && array_intersect($changed, config('permissions_catalog.sensitive')) !== []) {
            throw new \InvalidArgumentException('Only an admin may change sensitive permissions on a role.');
        }

        if ($roleName !== 'admin' && array_intersect($added, config('permissions_catalog.admin_floor')) !== []) {
            throw new \InvalidArgumentException('These permissions cannot be a default below admin.');
        }

        if (! $actor->hasRole('super_admin') && $roleName !== 'admin'
            && array_intersect($added, config('permissions_catalog.two_factor_when_granted')) !== []) {
            throw new \InvalidArgumentException('Only super_admin may give staff-management permissions to a role other than admin.');
        }

        if ($roleName === 'parent' && $added !== []) {
            throw new \InvalidArgumentException('The parent role holds no permissions.');
        }

        if (! $actor->hasRole('super_admin')) {
            foreach ($added as $permission) {
                if (! $actor->can($permission)) {
                    throw new \InvalidArgumentException("You cannot add a permission you do not hold: '{$permission}'.");
                }
            }
        }
    }
}
