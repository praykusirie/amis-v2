<?php

namespace App\Modules\Identity\Helpers;

use App\Models\User;

class PermissionHelper
{
    /**
     * Returns true when the user has a direct model_has_permissions grant (not via role).
     * Used to check if the section restriction on reports.generate applies.
     * Does NOT call hasPermissionTo() — reads the loaded permissions relation directly.
     */
    public static function userHasDirectGrant(User $user, string $permission): bool
    {
        return $user->permissions->contains('name', $permission);
    }
}
