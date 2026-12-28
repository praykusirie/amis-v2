<?php

namespace App\Modules\Reporting\Policies;

use App\Models\User;
use App\Modules\Reporting\Models\ReportCardBatch;

/** A batch belongs to its class: whoever may make that class's cards may see, retry and download it. Re-checked on every request and inside the job. */
class ReportCardBatchPolicy
{
    public function view(User $user, ReportCardBatch $batch): bool
    {
        $batch->loadMissing('schoolClass', 'levelTerm');

        return (new ReportCardPolicy)->generateClass($user, $batch->schoolClass, $batch->levelTerm);
    }

    public function retry(User $user, ReportCardBatch $batch): bool
    {
        return $this->view($user, $batch);
    }

    public function download(User $user, ReportCardBatch $batch): bool
    {
        return $this->view($user, $batch);
    }
}
