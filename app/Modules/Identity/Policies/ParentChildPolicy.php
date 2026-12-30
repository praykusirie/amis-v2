<?php

namespace App\Modules\Identity\Policies;

use App\Models\User;
use App\Modules\Identity\Support\OwnChildren;

/**
 * A guardian may open the portal pages of the pupils linked to them, and nothing else. Narrow on purpose: StudentPolicy::view is not loosened.
 * Called directly (not through Gate), because Gate::before would let a super admin through; the portal is for the guardian link alone.
 */
class ParentChildPolicy
{
    public function viewChild(User $user, int $studentId): bool
    {
        return $user->is_active && OwnChildren::forUser($user)->has($studentId);
    }
}
