<?php

namespace App\Modules\Identity;

use App\Models\User;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Policies\AuditEventPolicy;
use App\Modules\Identity\Models\Guardian;
use App\Modules\Identity\Models\PortalInvite;
use App\Modules\Identity\Models\RoleSetting;
use App\Modules\Identity\Models\StaffProfile;
use App\Modules\Identity\Models\UserPermissionRevoke;
use App\Modules\Identity\Policies\GuardianPolicy;
use App\Modules\Identity\Policies\PortalInvitePolicy;
use App\Modules\Identity\Policies\RoleSettingPolicy;
use App\Modules\Identity\Policies\StaffProfilePolicy;
use App\Modules\Identity\Policies\UserPermissionRevokePolicy;
use App\Modules\Identity\Policies\UserPolicy;
use App\Modules\Identity\Services\EffectivePermissionService;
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
        Gate::policy(StaffProfile::class, StaffProfilePolicy::class);
        Gate::policy(Guardian::class, GuardianPolicy::class);
        Gate::policy(PortalInvite::class, PortalInvitePolicy::class);
        Gate::policy(RoleSetting::class, RoleSettingPolicy::class);

        Gate::before(function (Authorizable $user, string $ability, array &$args = []) {
            if (is_string($args[0] ?? null) && ! class_exists($args[0])) {
                $guard = array_shift($args);
            }

            if ($user instanceof User) {
                // A deactivated account can do nothing, whatever its roles say.
                if ($user->is_active === false) {
                    return false;
                }

                if ($user->hasRole('super_admin')) {
                    return true;
                }

                if (app(EffectivePermissionService::class)->isRevoked($user, $ability)) {
                    return false;
                }
            }

            if (method_exists($user, 'checkPermissionTo')) {
                return $user->checkPermissionTo($ability, $guard ?? null) ?: null;
            }

            return null;
        });
    }
}
