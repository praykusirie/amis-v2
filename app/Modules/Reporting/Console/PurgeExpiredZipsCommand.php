<?php

namespace App\Modules\Reporting\Console;

use App\Modules\Core\Services\AuditService;
use App\Modules\Reporting\Models\ReportAsset;
use App\Modules\Reporting\Models\ReportCardBatch;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/** Daily: deletes class zips older than their 7 days and clears the path on the batch row. The PDFs of the cards themselves stay. */
class PurgeExpiredZipsCommand extends Command
{
    protected $signature = 'report-cards:purge-zips';

    protected $description = 'Delete expired report card zips';

    public function handle(): int
    {
        $count = 0;
        ReportCardBatch::whereNotNull('zip_path')->where('zip_expires_at', '<', now())->chunkById(100, function ($batches) use (&$count) {
            foreach ($batches as $batch) {
                Storage::disk(ReportAsset::DISK)->delete((string) $batch->zip_path);
                $batch->update(['zip_path' => null]);
                $count++;
            }
        });
        if ($count > 0) {
            AuditService::log(null, 'report_card.zips_purged', ReportCardBatch::class, 0, null, ['purged' => $count]);
        }
        $this->info("Purged {$count} expired zip(s).");

        return self::SUCCESS;
    }
}
