<?php

namespace App\Modules\Examinations\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use App\Modules\Examinations\Events\ExcuseDecided;
use App\Modules\Examinations\Exceptions\ExamException;
use App\Modules\Examinations\Models\ExaminationExcuseRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Approve or refuse a late request, once. */
class DecideExcuseAction
{
    public function execute(User $actor, ExaminationExcuseRequest $excuse, string $decision, ?string $note): void
    {
        Gate::forUser($actor)->authorize('decide', $excuse);
        $note = trim((string) $note) ?: null;
        if ($decision === 'rejected' && $note === null) {
            throw new ExamException('Say why the request is refused.', 'note');
        }

        DB::transaction(function () use ($actor, $excuse, $decision, $note): void {
            $locked = ExaminationExcuseRequest::whereKey($excuse->id)->lockForUpdate()->firstOrFail();
            if ($locked->teacher_id === $actor->id) {
                throw new ExamException('You cannot decide your own request.', 'note');
            }
            if ($locked->status !== 'pending') {
                throw new ExamException('This request has already been decided.', 'note');
            }
            $locked->update(['status' => $decision, 'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'review_note' => $note]);
            AuditService::log($actor, "examinations.excuse_{$decision}", 'examination_excuse_request', $locked->id, ['status' => 'pending'], ['status' => $decision]);
        });

        ExcuseDecided::dispatch($excuse->id);
    }
}
