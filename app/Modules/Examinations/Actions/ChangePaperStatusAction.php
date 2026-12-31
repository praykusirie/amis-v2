<?php

namespace App\Modules\Examinations\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use App\Modules\Examinations\Events\ExamApproved;
use App\Modules\Examinations\Events\ExamRejected;
use App\Modules\Examinations\Exceptions\ExamException;
use App\Modules\Examinations\Models\ExaminationSubmission;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** The only place a paper changes status. Read again under a row lock, so two people act once. */
class ChangePaperStatusAction
{
    /** What may follow what. Anything else is refused. */
    private const NEXT = ['submitted' => ['approved', 'rejected']];

    public function review(User $actor, ExaminationSubmission $paper, string $decision, ?string $comment): void
    {
        Gate::forUser($actor)->authorize('review', $paper);
        $comment = trim((string) $comment) ?: null;
        if ($decision === 'rejected' && $comment === null) {
            throw new ExamException('Say why the paper is rejected.', 'comment');
        }

        DB::transaction(function () use ($actor, $paper, $decision, $comment): void {
            $locked = ExaminationSubmission::whereKey($paper->id)->lockForUpdate()->firstOrFail();
            // Checked here, not only in the policy: super_admin passes every policy.
            if ($locked->submitted_by === $actor->id) {
                throw new ExamException('You cannot review your own paper.', 'comment');
            }
            if ($locked->document_type !== 'exam' || ! in_array($decision, self::NEXT[$locked->status] ?? [], true)) {
                throw new ExamException('This paper has already been decided.', 'comment');
            }
            $from = $locked->status;
            $locked->update([
                'status' => $decision, 'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'reviewer_comment' => $comment,
                'approved_at' => $decision === 'approved' ? now() : null,
            ]);
            AuditService::log($actor, "examinations.{$decision}", 'examination_submission', $locked->id, ['status' => $from], ['status' => $decision]);
        });

        $decision === 'approved' ? ExamApproved::dispatch($paper->id) : ExamRejected::dispatch($paper->id);
    }
}
