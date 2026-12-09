<?php

namespace App\Modules\Imports\Jobs;

use App\Modules\Imports\Models\Import;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

class CleanupOldImportsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(): void
    {
        $cutoff = now()->subDays(30);

        Import::query()
            ->where(function ($q) use ($cutoff) {
                $q->where('status', 'completed')->where('completed_at', '<', $cutoff)
                    ->orWhere(fn ($q2) => $q2->where('status', 'cancelled')->where('cancelled_at', '<', $cutoff));
            })
            ->each(function (Import $import) {
                // Delete the uploaded file
                if ($import->stored_path && Storage::disk('private')->exists($import->stored_path)) {
                    Storage::disk('private')->delete($import->stored_path);
                }

                // Nullify all row payloads (keep status/messages/result for audit trail)
                $import->rows()->update(['payload' => null]);

                $import->update(['stored_path' => '']);
            });
    }
}
