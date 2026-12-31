<?php

namespace App\Modules\Examinations\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use App\Modules\Examinations\Exceptions\ExamException;
use App\Modules\Examinations\Models\ExaminationSubmission;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** The print coordinator corrects the number of copies of a job that is waiting to print. */
class AdjustCopiesAction
{
    public function execute(User $actor, ExaminationSubmission $paper, int $copies): void
    {
        Gate::forUser($actor)->authorize('editCopies', $paper);

        DB::transaction(function () use ($actor, $paper, $copies): void {
            $locked = ExaminationSubmission::whereKey($paper->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'approved') {
                throw new ExamException('Copies can be changed only while the job is waiting to print.', 'copies_required');
            }
            $before = $locked->copies_required;
            $locked->update(['copies_required' => $copies]);
            AuditService::log($actor, 'examinations.copies_changed', 'examination_submission', $locked->id, ['copies' => $before], ['copies' => $copies]);
        });
    }
}
