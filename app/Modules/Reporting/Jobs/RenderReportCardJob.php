<?php

namespace App\Modules\Reporting\Jobs;

use App\Modules\Reporting\Models\ReportAsset;
use App\Modules\Reporting\Models\ReportCard;
use App\Modules\Reporting\Support\CardException;
use App\Modules\Reporting\Support\CardPdf;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** Draws one prepared card. Safe to run twice: a ready card is left alone. A failure keeps only a short code, never a name or mark. */
class RenderReportCardJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 120;

    public function __construct(public int $cardId) {}

    public function handle(CardPdf $pdf): void
    {
        $card = DB::transaction(function () {
            $card = ReportCard::with('template')->lockForUpdate()->find($this->cardId);
            // A card stuck in "rendering" for 10 minutes belonged to a worker that died: draw it again.
            $stuck = $card?->render_state === 'rendering' && $card->updated_at->lt(now()->subMinutes(10));
            if ($card === null || $card->render_state === 'ready' || ($card->render_state === 'rendering' && ! $stuck)) {
                return null;
            }
            $card->update(['render_state' => 'rendering', 'failure_code' => null]);

            return $card;
        });
        if ($card === null) {
            return;
        }

        try {
            $bytes = $pdf->render($card);
            $path = 'report-cards/'.$card->uuid.'.pdf';
            Storage::disk(ReportAsset::DISK)->put($path, $bytes);
            $card->update(['render_state' => 'ready', 'pdf_path' => $path, 'failure_code' => null]);
        } catch (CardException $e) {
            $card->update(['render_state' => 'failed', 'failure_code' => $e->failureCode]);
        } catch (Throwable $e) {
            // Ids and the exception class only: a database error message carries the bound values (names, comments).
            Log::warning('report_card.render_failed', ['card_id' => $card->id, 'exception' => $e::class]);
            $card->update(['render_state' => 'failed', 'failure_code' => 'render_failed']);
        }
    }
}
