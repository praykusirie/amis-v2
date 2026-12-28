<?php

namespace App\Modules\Reporting\Jobs;

use App\Modules\Core\Services\AuditService;
use App\Modules\Reporting\Actions\BuildBatchZipAction;
use App\Modules\Reporting\Actions\GenerateReportCardAction;
use App\Modules\Reporting\Models\ReportCard;
use App\Modules\Reporting\Models\ReportCardBatch;
use App\Modules\Reporting\Models\ReportCardBatchItem;
use App\Modules\Reporting\Models\ReportCardTerm;
use App\Modules\Reporting\Support\CardException;
use App\Modules\Reporting\Support\CardPdf;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Makes the cards of one class in chunks that stop after BUDGET_SECONDS and queue themselves again from the cursor (the freeze-job pattern).
 * Every card is prepared and drawn on its own; a card that fails keeps a short code and the class goes on. Access and the open term are
 * checked again at the start of every run. The last run builds the zip. One worker at a time per batch (a cache lock), so a job the queue
 * delivers twice, or a stale run started again while the old worker lives, never makes the same cards twice.
 */
class GenerateClassReportCardsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const BUDGET_SECONDS = 25;

    /** Seconds the batch lock is held at most; longer than the job timeout, so a dead worker frees the batch by itself. */
    private const LOCK_SECONDS = 120;

    public int $tries = 1;

    /** Under the database queue's default retry_after (90 s), so the queue never hands the job to a second worker while this one is alive. */
    public int $timeout = 80;

    public function __construct(private readonly int $batchId, private readonly int $budgetSeconds = self::BUDGET_SECONDS) {}

    public function handle(GenerateReportCardAction $action, CardPdf $pdf, BuildBatchZipAction $zip): void
    {
        $lock = Cache::lock($this->lockName(), self::LOCK_SECONDS);
        if (! $lock->get()) {
            return;
        }
        try {
            $again = $this->run($action, $pdf, $zip);
        } finally {
            $lock->release();
        }
        // Queued only after the lock is free: on the sync driver the next chunk runs right here.
        if ($again) {
            self::dispatch($this->batchId, $this->budgetSeconds);
        }
    }

    public function failed(Throwable $e): void
    {
        $batch = ReportCardBatch::with('requester')->find($this->batchId);
        if ($batch === null || ! $batch->isActive()) {
            return;
        }
        // The queue calls this when a second delivery of a job that is still running exceeds its attempts: that worker is alive and holds the lock.
        $lock = Cache::lock($this->lockName(), self::LOCK_SECONDS);
        if (! $lock->get()) {
            return;
        }
        try {
            // No exception text: it can hold names or marks. The queue's failed_jobs row has it for the developer.
            $this->stop($batch, 'job_failed');
        } finally {
            $lock->release();
        }
    }

    /** @return bool true when the budget ran out and another run must continue from the cursor */
    private function run(GenerateReportCardAction $action, CardPdf $pdf, BuildBatchZipAction $zip): bool
    {
        $started = microtime(true);
        $batch = ReportCardBatch::with(['requester', 'schoolClass', 'levelTerm'])->find($this->batchId);
        if ($batch === null || ! $batch->isActive()) {
            return false;
        }
        $batch->update(['status' => 'running', 'started_at' => $batch->started_at ?? now()]);

        $actor = $batch->requester;
        if ($actor === null || ! Gate::forUser($actor)->allows('generateClass', [ReportCard::class, $batch->schoolClass, $batch->levelTerm])) {
            $this->stop($batch, 'access_lost');

            return false;
        }
        if (! ReportCardTerm::isOpen($batch->level_term_id, $batch->section_id)) {
            $this->stop($batch, 'term_not_open');

            return false;
        }

        $done = $batch->done;
        $failed = $batch->failed;
        do {
            $item = $batch->items()->where('state', 'pending')->where('student_id', '>', $batch->cursor)->orderBy('student_id')->with('student')->first();
            if ($item === null) {
                $this->finish($batch, $zip);

                return false;
            }
            $this->makeCard($action, $pdf, $batch, $item) ? $done++ : $failed++;
            $batch->update(['cursor' => $item->student_id, 'done' => $done, 'failed' => $failed]);
        } while (microtime(true) - $started < $this->budgetSeconds);

        return true;
    }

    /** @return bool true when the card is ready */
    private function makeCard(GenerateReportCardAction $action, CardPdf $pdf, ReportCardBatch $batch, ReportCardBatchItem $item): bool
    {
        try {
            $card = $action->prepare($batch->requester, $item->student, $batch->levelTerm);
            $unchanged = ! $card->wasRecentlyCreated && $card->render_state === 'ready';
            if ($card->render_state !== 'ready') {
                (new RenderReportCardJob($card->id))->handle($pdf);
                $card->refresh();
            }
            if ($card->render_state === 'ready') {
                $item->update(['state' => 'done', 'report_card_id' => $card->id, 'failure_code' => null, 'unchanged' => $unchanged]);

                return true;
            }
            // Still "rendering": another worker (the single-card page) is drawing it right now. Retry failed will look again.
            $code = $card->render_state === 'rendering' ? 'being_made' : ($card->failure_code ?? 'render_failed');
            $item->update(['state' => 'failed', 'report_card_id' => $card->id, 'failure_code' => $code]);
        } catch (CardException $e) {
            $item->update(['state' => 'failed', 'failure_code' => $e->failureCode]);
        } catch (AuthorizationException) {
            $item->update(['state' => 'failed', 'failure_code' => 'access_lost']);
        } catch (Throwable $e) {
            // Ids and the exception class only: the message of a database error carries the bound values (names, comments).
            Log::warning('report_card.item_failed', ['batch_id' => $batch->id, 'student_id' => $item->student_id, 'exception' => $e::class]);
            $item->update(['state' => 'failed', 'failure_code' => 'render_failed']);
        }

        return false;
    }

    private function finish(ReportCardBatch $batch, BuildBatchZipAction $zip): void
    {
        try {
            $zip->execute($batch);
        } catch (Throwable $e) {
            Log::warning('report_card.zip_failed', ['batch_id' => $batch->id, 'exception' => $e::class]);
            $this->stop($batch, 'zip_failed');

            return;
        }
        $batch->update([
            'status' => 'done', 'finished_at' => now(), 'done' => $batch->items()->where('state', 'done')->count(), 'failed' => $batch->items()->where('state', 'failed')->count(),
        ]);
        AuditService::log($batch->requester, 'report_card.batch_finished', ReportCardBatch::class, $batch->id, null, [
            'class_id' => $batch->class_id, 'level_term_id' => $batch->level_term_id, 'total' => $batch->total, 'done' => $batch->done, 'failed' => $batch->failed,
            'zip_files' => $batch->zip_files, 'zip_drafts' => $batch->zip_drafts,
        ]);
    }

    private function stop(ReportCardBatch $batch, string $code): void
    {
        $batch->update(['status' => 'failed', 'failure_code' => $code, 'finished_at' => now()]);
        AuditService::log($batch->requester, 'report_card.batch_failed', ReportCardBatch::class, $batch->id, null, [
            'class_id' => $batch->class_id, 'level_term_id' => $batch->level_term_id, 'code' => $code,
        ]);
    }

    private function lockName(): string
    {
        return 'report-card-batch:'.$this->batchId;
    }
}
