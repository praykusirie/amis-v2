<?php

namespace App\Modules\Core\Policies;

use App\Models\User;
use App\Modules\Core\Models\AuditEvent;

class AuditEventPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('management.assign_users');
    }

    public function view(User $user, AuditEvent $auditEvent): bool
    {
        return $user->can('management.assign_users');
    }
}
