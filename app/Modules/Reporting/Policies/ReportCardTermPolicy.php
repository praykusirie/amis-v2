<?php

namespace App\Modules\Reporting\Policies;

use App\Models\User;
use App\Modules\Reporting\Models\ReportCardTerm;

/** The term screen and its reasons are for admins only. */
class ReportCardTermPolicy
{
    public function update(User $user): bool
    {
        return (new ReportCardPolicy)->openTerm($user);
    }

    public function viewReason(User $user, ReportCardTerm $term): bool
    {
        return $this->update($user);
    }
}
