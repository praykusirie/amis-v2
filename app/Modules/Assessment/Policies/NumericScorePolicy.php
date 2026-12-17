<?php

namespace App\Modules\Assessment\Policies;

use App\Models\User;
use App\Modules\Assessment\Models\NumericScore;

/** Admin-level only until the marks grid (3.4) brings the class and subject rules. No deletes. */
class NumericScorePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->adminLevel($user);
    }

    public function view(User $user, NumericScore $score): bool
    {
        return $this->adminLevel($user);
    }

    public function create(User $user): bool
    {
        return $this->adminLevel($user);
    }

    public function update(User $user, NumericScore $score): bool
    {
        return $this->adminLevel($user);
    }

    private function adminLevel(User $user): bool
    {
        return $user->hasRole(['super_admin', 'admin']) && $user->can('results.save');
    }
}
