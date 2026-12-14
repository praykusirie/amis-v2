<?php

namespace App\Modules\Identity\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use App\Modules\Identity\Services\EffectivePermissionService;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\PermissionRegistrar;

/** The lock, authorization, version check, cache reset and audit shared by grant, revoke and reset. */
class UserPermissionChange
{
    /**
     * @param  Closure(User, User): void  $change
     * @param  array<string, string>  $context
     */
    public function apply(?User $actor, User $target, string $action, ?string $reason, ?string $version, Closure $change, array $context = []): void
    {
        if ($actor === null) {
            throw new \InvalidArgumentException('An actor is required to change permissions.');
        }

        DB::transaction(function () use ($actor, $target, $action, $reason, $version, $change, $context) {
            $locked = User::lockForUpdate()->findOrFail($target->id);
            Gate::forUser($actor)->authorize('managePermissions', $locked);
            app(EffectivePermissionService::class)->assertCurrent($locked, $version);

            $before = $this->snapshot($locked);
            $change($actor, $locked);
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            AuditService::log($actor, $action, User::class, $locked->id, $before, array_filter([
                ...$this->snapshot($locked),
                ...$context,
                'target_name' => $locked->name,
                'actor_roles' => $actor->getRoleNames()->all(),
                'reason' => $reason,
            ], fn ($value) => $value !== null));
        });

        $target->unsetRelation('permissions');
    }

    /**
     * Pinned permissions are super_admin's to give or take, sensitive ones admin's and super_admin's.
     *
     * @param  iterable<string>  $permissions
     *
     * @throws \InvalidArgumentException
     */
    public static function assertNotReserved(User $actor, iterable $permissions): void
    {
        if ($actor->hasRole('super_admin')) {
            return;
        }

        $reserved = config('permissions_catalog.pinned');

        if (! $actor->hasRole('admin')) {
            $reserved = [...$reserved, ...config('permissions_catalog.sensitive')];
        }

        foreach ($permissions as $permission) {
            if (in_array($permission, $reserved, true)) {
                throw new \InvalidArgumentException("You may not change '{$permission}' for another account.");
            }
        }
    }

    /** @return array{grants: string[], revokes: string[]} */
    private function snapshot(User $user): array
    {
        return [
            'grants' => $user->permissions()->pluck('name')->all(),
            'revokes' => $user->permissionRevokes()
                ->join('permissions', 'permissions.id', '=', 'user_permission_revokes.permission_id')
                ->pluck('permissions.name')
                ->all(),
        ];
    }
}
