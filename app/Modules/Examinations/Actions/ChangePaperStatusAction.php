<?php

namespace App\Modules\Examinations\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use App\Modules\Examinations\Events\ExamApproved;
use App\Modules\Examinations\Events\ExamRejected;
use App\Modules\Examinations\Events\PaperPrinted;
use App\Modules\Examinations\Exceptions\ExamException;
use App\Modules\Examinations\Models\ExaminationSubmission;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/** The only place a paper changes status. Read again under a row lock, so two people act once. */
class ChangePaperStatusAction
{
    /** What may follow what. Anything else is refused. */
    private const NEXT = ['submitted' => ['approved', 'rejected'], 'approved' => ['printed'], 'printed' => ['printed']];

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
            if ($locked->document_type !== 'exam' || $locked->status !== 'submitted' || ! in_array($decision, self::NEXT['submitted'], true)) {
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

    /**
     * Marks several waiting jobs as printed in one batch, all or none. The first person wins: a job already printed refuses the whole batch.
     *
     * @param  array<string, int>  $copies  copies printed, by paper uuid
     * @return int how many were marked
     */
    public function markPrinted(User $actor, array $copies): int
    {
        $copies = array_change_key_case($copies); // the database matches ids in any case
        $papers = ExaminationSubmission::whereIn('uuid', array_keys($copies))->get();
        foreach ($papers as $paper) {
            Gate::forUser($actor)->authorize('print', $paper);
        }

        DB::transaction(function () use ($actor, $papers, $copies): void {
            // Locked in id order, so two batches that share jobs cannot deadlock.
            $locked = ExaminationSubmission::whereKey($papers->modelKeys())->orderBy('id')->lockForUpdate()->with('printer:id,name')->get();
            $batch = 'B-'.now()->format('Ymd').'-'.Str::upper(Str::random(8));
            foreach ($locked as $job) {
                if ($job->status === 'printed') {
                    throw new ExamException("\"{$job->title}\" was already printed by ".($job->printer->name ?? 'someone').'.', 'print');
                }
                if (! in_array('printed', self::NEXT[$job->status] ?? [], true)) {
                    throw new ExamException('One of these jobs is not waiting to print.', 'print');
                }
                $from = $job->status;
                $job->update([
                    'status' => 'printed', 'printed_by' => $actor->id, 'printed_at' => now(), 'copies_printed' => $copies[$job->uuid],
                    'print_count' => $job->print_count + 1, 'print_batch' => $batch,
                ]);
                AuditService::log($actor, 'examinations.printed', 'examination_submission', $job->id, ['status' => $from], [
                    'status' => 'printed', 'copies_printed' => $copies[$job->uuid], 'batch' => $batch,
                ]);
            }
        });

        foreach ($papers as $paper) {
            PaperPrinted::dispatch($paper->id);
        }

        return $papers->count();
    }

    /** Printed again: the job stays printed by whoever printed it first, the count goes up and the audit says who did it. */
    public function reprint(User $actor, ExaminationSubmission $paper): void
    {
        Gate::forUser($actor)->authorize('print', $paper);

        DB::transaction(function () use ($actor, $paper): void {
            $locked = ExaminationSubmission::whereKey($paper->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'printed') {
                throw new ExamException('Only a printed job can be reprinted.', 'print');
            }
            $before = $locked->print_count;
            $locked->update(['print_count' => $before + 1]);
            AuditService::log($actor, 'examinations.reprinted', 'examination_submission', $locked->id, ['print_count' => $before], ['print_count' => $before + 1]);
        });

        PaperPrinted::dispatch($paper->id);
    }
}
