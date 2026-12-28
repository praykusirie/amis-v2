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
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Gate;
use Throwable;

/**
 * Makes the cards of one class in chunks that stop after BUDGET_SECONDS and queue themselves again from the cursor (the freeze-job pattern).
 * Every card is prepared and drawn on its own; a card that fails keeps a short code and the class goes on. Access and the open term are
 * checked again at the start of every run. The last run builds the zip.
 */
class GenerateClassReportCardsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const BUDGET_SECONDS = 25;

    public int $tries = 1;

    public int $timeout = 240;

    public function __construct(private readonly int $batchId, private readonly int $budgetSeconds = self::BUDGET_SECONDS) {}

    public function handle(GenerateReportCardAction $action, CardPdf $pdf, BuildBatchZipAction $zip): void
    {
        $started = microtime(true);
        $batch = ReportCardBatch::with(['requester', 'schoolClass', 'levelTerm'])->find($this->batchId);
        if ($batch === null || ! $batch->isActive()) {
            return;
        }
        $batch->update(['status' => 'running', 'started_at' => $batch->started_at ?? now()]);

        $actor = $batch->requester;
        if ($actor === null || ! Gate::forUser($actor)->allows('generateClass', [ReportCard::class, $batch->schoolClass, $batch->levelTerm])) {
            $this->stop($batch, 'access_lost');

            return;
        }
        if (! ReportCardTerm::isOpen($batch->level_term_id, $batch->section_id)) {
            $this->stop($batch, 'term_not_open');

            return;
        }

        do {
            $item = $batch->items()->where('state', 'pending')->where('student_id', '>', $batch->cursor)->orderBy('student_id')->with('student')->first();
            if ($item === null) {
                $this->finish($batch, $zip);

                return;
            }
            $this->makeCard($action, $pdf, $batch, $item);
            $batch->update([
                'cursor' => $item->student_id,
                'done' => $batch->items()->where('state', 'done')->count(),
                'failed' => $batch->items()->where('state', 'failed')->count(),
            ]);
        } while (microtime(true) - $started < $this->budgetSeconds);

        self::dispatch($batch->id, $this->budgetSeconds);
    }

    public function failed(Throwable $e): void
    {
        $batch = ReportCardBatch::with('requester')->find($this->batchId);
        if ($batch === null || ! $batch->isActive()) {
            return;
        }
        // No exception text: it can hold names or marks. The queue's failed_jobs row has it for the developer.
        $this->stop($batch, 'job_failed');
    }

    private function makeCard(GenerateReportCardAction $action, CardPdf $pdf, ReportCardBatch $batch, ReportCardBatchItem $item): void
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
            } else {
                $item->update(['state' => 'failed', 'report_card_id' => $card->id, 'failure_code' => $card->failure_code ?? 'render_failed']);
            }
        } catch (CardException $e) {
            $item->update(['state' => 'failed', 'failure_code' => $e->failureCode]);
        } catch (Throwable $e) {
            report($e);
            $item->update(['state' => 'failed', 'failure_code' => 'render_failed']);
        }
    }

    private function finish(ReportCardBatch $batch, BuildBatchZipAction $zip): void
    {
        $zip->execute($batch);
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
}
