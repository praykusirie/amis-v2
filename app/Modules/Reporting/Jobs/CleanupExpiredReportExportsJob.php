<?php

namespace App\Modules\Reporting\Jobs;

use App\Modules\Reporting\Models\ReportExport;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

/** Daily: deletes the files of expired exports and fails exports stuck in "running". */
class CleanupExpiredReportExportsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(): void
    {
        ReportExport::where('status', 'ready')->where('expires_at', '<', now())->each(function (ReportExport $export) {
            if ($export->file_path !== null) {
                Storage::disk('private')->delete($export->file_path);
            }
            $export->update(['status' => 'expired', 'file_path' => null]);
        });

        ReportExport::where('status', 'running')->where('started_at', '<', now()->subMinutes(15))
            ->update(['status' => 'failed', 'failure_code' => 'error', 'finished_at' => now()]);
    }
}
