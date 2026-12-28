<?php

namespace App\Modules\Reporting\Actions;

use App\Modules\Reporting\Models\ReportAsset;
use App\Modules\Reporting\Models\ReportCardBatch;
use App\Modules\Reporting\Models\ReportCardBatchItem;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Collection;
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
        $old = $batch->zip_path;

        $items = $batch->items()->where('state', 'done')->with(['student', 'card'])->get()
            ->filter(fn ($i) => $i->card !== null && $i->card->render_state === 'ready' && $i->card->pdf_path !== null && $i->student !== null && $disk->exists($i->card->pdf_path))
            ->sortBy('student_id');
        if ($items->isEmpty()) {
            $batch->update(['zip_path' => null, 'zip_files' => 0, 'zip_drafts' => 0, 'zip_expires_at' => null]);
            if ($old !== null) {
                $disk->delete($old);
            }

            return;
        }

        $tmp = tempnam(sys_get_temp_dir(), 'rcz');
        try {
            $drafts = $this->write($tmp, $items, $disk);
            $path = 'report-cards/zips/'.$batch->uuid.'-'.bin2hex(random_bytes(4)).'.zip';
            $stream = fopen($tmp, 'rb');
            try {
                $disk->put($path, $stream);
            } finally {
                fclose($stream);
            }
        } finally {
            // The file holds pupils' cards: it never stays in the temp folder, whatever went wrong.
            @unlink($tmp);
        }

        $batch->update([
            'zip_path' => $path, 'zip_files' => $items->count(), 'zip_drafts' => $drafts, 'zip_expires_at' => now()->addDays(ReportCardBatch::ZIP_DAYS),
        ]);
        // The old zip goes only once the new one is stored, so a failed rebuild never leaves the row pointing at a deleted file.
        if ($old !== null) {
            $disk->delete($old);
        }
    }

    /**
     * @param  Collection<int, ReportCardBatchItem>  $items
     * @return int how many of the files are DRAFT
     */
    private function write(string $tmp, Collection $items, Filesystem $disk): int
    {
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
        if (! $zip->close()) {
            throw new RuntimeException('zip_close_failed');
        }

        return $drafts;
    }

    /** Every character that is not a letter or digit is dropped, so a name can never carry a path or a space. */
    private function clean(string $text): string
    {
        return preg_replace('/[^A-Za-z0-9]/', '', $text) ?? '';
    }
}
