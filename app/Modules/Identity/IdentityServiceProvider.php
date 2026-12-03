<?php

namespace App\Modules\Identity;

use App\Models\User;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Policies\AuditEventPolicy;
use App\Modules\Identity\Models\UserPermissionRevoke;
use App\Modules\Identity\Policies\UserPermissionRevokePolicy;
use App\Modules\Identity\Policies\UserPolicy;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class IdentityServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/routes.php');

        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(UserPermissionRevoke::class, UserPermissionRevokePolicy::class);
        Gate::policy(AuditEvent::class, AuditEventPolicy::class);

        // Single Gate::before that owns the full permission check.
        // Spatie's own register_permission_check_method is set to false in config/permission.php.
        Gate::before(function (Authorizable $user, string $ability, array &$args = []) {
            // Replicate spatie's guard extraction: shift a non-class string from args as the guard name.
            if (is_string($args[0] ?? null) && ! class_exists($args[0])) {
                $guard = array_shift($args);
            }

            // super_admin bypasses every check.
            if (method_exists($user, 'hasRole') && $user->hasRole('super_admin')) {
                return true;
            }

            // A revoke entry blocks the ability even when the role or a direct grant would otherwise pass.
            if (
                method_exists($user, 'permissionRevokes')
                && $user->permissionRevokes()
                    ->join('permissions', 'permissions.id', '=', 'user_permission_revokes.permission_id')
                    ->where('permissions.name', $ability)
                    ->exists()
            ) {
                return false;
            }

            // Fall back to spatie's permission check; return null (not false) when not found
            // so that policies and other Gate checks can still run.
            if (method_exists($user, 'checkPermissionTo')) {
                return $user->checkPermissionTo($ability, $guard ?? null) ?: null;
            }

            return null;
        });
    }
}
