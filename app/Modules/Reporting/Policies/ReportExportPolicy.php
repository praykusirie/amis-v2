<?php

namespace App\Modules\Reporting\Policies;

use App\Models\User;
use App\Modules\Reporting\Models\ReportExport;

/** Exports are private to the person who asked, and need the export right (files.download) every time. */
class ReportExportPolicy
{
    public function create(User $user): bool
    {
        return $user->is_active && $user->can('files.download');
    }

    public function viewAny(User $user): bool
    {
        return $this->create($user);
    }

    public function view(User $user, ReportExport $export): bool
    {
        return $this->create($user) && $export->user_id === $user->id;
    }

    public function download(User $user, ReportExport $export): bool
    {
        return $this->view($user, $export);
    }

    public function delete(User $user, ReportExport $export): bool
    {
        return $this->view($user, $export);
    }
}
