<?php

namespace App\Modules\Examinations\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use App\Modules\Examinations\Exceptions\ExamException;
use App\Modules\Examinations\Models\ExaminationSubmission;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** The teacher may change the number of copies until a reviewer has decided. */
class ChangeCopiesAction
{
    public function execute(User $actor, ExaminationSubmission $paper, int $copies): void
    {
        Gate::forUser($actor)->authorize('changeCopies', $paper);

        DB::transaction(function () use ($actor, $paper, $copies): void {
            $locked = ExaminationSubmission::whereKey($paper->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'submitted') {
                throw new ExamException('The reviewer has already decided. Ask the print coordinator to change the copies.', 'copies_required');
            }
            $before = $locked->copies_required;
            $locked->update(['copies_required' => $copies]);
            AuditService::log($actor, 'examinations.copies_changed', 'examination_submission', $locked->id, ['copies' => $before], ['copies' => $copies]);
        });
    }
}
