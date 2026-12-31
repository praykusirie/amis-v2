<?php

namespace App\Modules\Identity\Policies;

use App\Models\User;
use App\Modules\Identity\Models\RoleSetting;
use App\Modules\Identity\Services\RoleLadder;

/**
 * Who may see and change a role's ladder settings. Built-in roles are never edited or deleted here, and nobody edits a role
 * of their own level or above. super_admin is bypassed by Gate::before.
 */
class RoleSettingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('roles.manage');
    }

    public function view(User $user, RoleSetting $setting): bool
    {
        return $user->can('roles.manage') && $this->below($user, $setting);
    }

    public function create(User $user): bool
    {
        return $user->can('roles.manage');
    }

    public function update(User $user, RoleSetting $setting): bool
    {
        return $user->can('roles.manage') && ! $setting->is_system && $this->below($user, $setting);
    }

    public function delete(User $user, RoleSetting $setting): bool
    {
        return $this->update($user, $setting);
    }

    private function below(User $user, RoleSetting $setting): bool
    {
        return app(RoleLadder::class)->rankOfUser($user) > $setting->rank;
    }
}
