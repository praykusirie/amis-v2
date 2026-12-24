<?php

namespace App\Modules\Reporting\Policies;

use App\Models\User;
use App\Modules\Core\Models\Setting;

/** Report settings (head names, motto): reports.templates.manage. */
class ReportSettingPolicy
{
    public function update(User $user, ?Setting $setting = null): bool
    {
        return $user->is_active && $user->can('reports.templates.manage');
    }
}
