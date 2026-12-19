<?php

namespace App\Modules\Reporting\Policies;

use App\Models\User;
use App\Modules\Reporting\Contracts\ReportDefinition;

/** Opening a report needs the ability that guards its data; copying it out also needs files.download. Class scope is checked by the definition. */
class ReportPolicy
{
    public function view(User $user, ReportDefinition $report): bool
    {
        return $user->is_active && $user->can($report->ability());
    }

    public function export(User $user, ReportDefinition $report): bool
    {
        return $this->view($user, $report) && $user->can('files.download');
    }
}
