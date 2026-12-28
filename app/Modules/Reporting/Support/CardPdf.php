<?php

namespace App\Modules\Reporting\Support;

use App\Modules\Reporting\Models\ReportAsset;
use App\Modules\Reporting\Models\ReportCard;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Draws one card to PDF bytes from its stored payload. Dompdf runs with remote files and PHP switched off; every image is a data URI read
 * from the private disk and checked against the sha256 the card was prepared with. A single-page layout shrinks its font from 11 px down
 * to its minimum, then fails with `too_long`: a card is never split over two pages. No gd means no PDF, with a clear error.
 */
class CardPdf
{
    /** Test seam: null = ask PHP. */
    public static ?bool $gdLoaded = null;

    public static function gdAvailable(): bool
    {
        return self::$gdLoaded ?? extension_loaded('gd');
    }

    public function render(ReportCard $card): string
    {
        $payload = $card->payload;
        $template = $card->template;
        $images = $this->images($payload['assets'] ?? []);
        $singlePage = $payload['template']['key'] === 'secondary';
        $sizes = $singlePage ? range(11, (int) ($template->config['min_font_px'] ?? 9)) : [10];

        foreach ($sizes as $px) {
            $html = view($template->view, ['d' => $payload, 'img' => $images, 'printedOn' => Carbon::parse($card->printed_on)->format('j M Y'), 'px' => $px])->render();
            try {
                $dompdf = new Dompdf($this->options());
                $dompdf->loadHtml($html);
                $dompdf->setPaper('A4', 'portrait');
                $dompdf->render();
            } catch (Throwable $e) {
                // The class only: a Dompdf message can quote the page it was drawing.
                Log::warning('report_card.draw_failed', ['card_id' => $card->id, 'exception' => $e::class]);
                throw new CardException('render_failed');
            }
            if (! $singlePage || $dompdf->getCanvas()->get_page_count() === 1) {
                return (string) $dompdf->output();
            }
        }

        throw new CardException('too_long');
    }

    private function options(): Options
    {
        $o = new Options;
        $o->set('isRemoteEnabled', false);
        $o->set('isPhpEnabled', false);
        $o->set('isJavascriptEnabled', false);
        $o->set('defaultFont', 'DejaVu Sans');
        $o->set('chroot', storage_path('app/private'));

        return $o;
    }

    /**
     * @param  array<string, array{sha256: string, mime: string, slot: string}>  $assets
     * @return array<string, string> asset key => data URI
     */
    private function images(array $assets): array
    {
        if ($assets === []) {
            return [];
        }
        if (! self::gdAvailable()) {
            throw new CardException('gd_missing');
        }

        $out = [];
        $disk = Storage::disk(ReportAsset::DISK);
        foreach ($assets as $key => $a) {
            $row = ReportAsset::where('slot', $a['slot'])->first();
            $bytes = $row !== null && $disk->exists($row->path) ? $disk->get($row->path) : null;
            if ($bytes === null || hash('sha256', $bytes) !== $a['sha256']) {
                throw new CardException('asset_changed');
            }
            $out[$key] = 'data:'.$a['mime'].';base64,'.base64_encode($bytes);
        }

        return $out;
    }
}
