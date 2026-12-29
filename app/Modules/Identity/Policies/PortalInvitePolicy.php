<?php

namespace App\Modules\Identity\Policies;

use App\Models\User;
use App\Modules\Identity\Models\Guardian;

/**
 * Who may open the doors of the parent portal. Always both rights (`parents.manage` for the portal, `guardians.manage`
 * with the guardian in the actor's scope, through GuardianPolicy::update), so no one gets in by holding only one of them.
 */
class PortalInvitePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('parents.manage');
    }

    public function issue(User $user, Guardian $guardian): bool
    {
        return $user->is_active && $user->can('parents.manage') && app(GuardianPolicy::class)->update($user, $guardian);
    }

    public function revoke(User $user, Guardian $guardian): bool
    {
        return $this->issue($user, $guardian);
    }

    /** Joining a guardian to an existing STAFF sign-in changes who a staff account can see, so admins only. */
    public function linkStaff(User $user, Guardian $guardian): bool
    {
        return $user->hasRole(['super_admin', 'admin']) && $this->issue($user, $guardian);
    }
}
