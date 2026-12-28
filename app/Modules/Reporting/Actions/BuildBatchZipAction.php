<?php

namespace App\Modules\Reporting\Actions;

use App\Modules\Reporting\Models\ReportAsset;
use App\Modules\Reporting\Models\ReportCardBatch;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * The last step of a batch: one zip of this batch's pupils whose card is READY (never a failed or missing one). A card made from unreleased
 * results is a DRAFT and its file name starts with DRAFT_, so nobody sends it to parents by mistake. The zip expires after 7 days.
 */
class BuildBatchZipAction
{
    public function execute(ReportCardBatch $batch): void
    {
        $disk = Storage::disk(ReportAsset::DISK);
        if ($batch->zip_path !== null) {
            $disk->delete($batch->zip_path);
        }

        $items = $batch->items()->where('state', 'done')->with(['student', 'card'])->get()
            ->filter(fn ($i) => $i->card !== null && $i->card->render_state === 'ready' && $i->card->pdf_path !== null && $i->student !== null)
            ->sortBy('student_id');
        if ($items->isEmpty()) {
            $batch->update(['zip_path' => null, 'zip_files' => 0, 'zip_drafts' => 0, 'zip_expires_at' => null]);

            return;
        }

        $tmp = tempnam(sys_get_temp_dir(), 'rcz');
        $zip = new ZipArchive;
        if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('zip_open_failed');
        }
        $names = [];
        $drafts = 0;
        foreach ($items as $item) {
            $card = $item->card;
            $student = $item->student;
            $base = $this->clean((string) $student->admission_number).'_'.$this->clean($student->first_name.$student->last_name);
            $base = ($card->provisional ? 'DRAFT_' : '').$base;
            $name = $base.'.pdf';
            for ($n = 2; isset($names[$name]); $n++) {
                $name = $base.'-'.$n.'.pdf';
            }
            $names[$name] = true;
            $zip->addFromString($name, (string) $disk->get($card->pdf_path));
            $drafts += $card->provisional ? 1 : 0;
        }
        $zip->close();

        $path = 'report-cards/zips/'.$batch->uuid.'-'.bin2hex(random_bytes(4)).'.zip';
        $stream = fopen($tmp, 'rb');
        $disk->put($path, $stream);
        fclose($stream);
        unlink($tmp);

        $batch->update([
            'zip_path' => $path, 'zip_files' => $items->count(), 'zip_drafts' => $drafts, 'zip_expires_at' => now()->addDays(ReportCardBatch::ZIP_DAYS),
        ]);
    }

    /** Every character that is not a letter or digit is dropped, so a name can never carry a path or a space. */
    private function clean(string $text): string
    {
        return preg_replace('/[^A-Za-z0-9]/', '', $text) ?? '';
    }
}
