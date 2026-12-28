<?php

namespace App\Modules\Core\Policies;

use App\Models\User;
use App\Modules\Core\Models\SavedView;

class SavedViewPolicy
{
    public function delete(User $user, SavedView $savedView): bool
    {
        return $savedView->user_id === $user->id;
    }
}
