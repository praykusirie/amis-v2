<?php

namespace App\Modules\Core\Policies;

use App\Models\User;
use App\Modules\Core\Models\Term;

class TermPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('terms.view');
    }

    public function view(User $user, Term $term): bool
    {
        return $user->can('terms.view');
    }

    public function create(User $user): bool
    {
        return $user->can('terms.manage');
    }

    public function update(User $user, Term $term): bool
    {
        return $user->can('terms.manage');
    }

    public function delete(User $user, Term $term): bool
    {
        return $user->can('terms.manage');
    }
}
