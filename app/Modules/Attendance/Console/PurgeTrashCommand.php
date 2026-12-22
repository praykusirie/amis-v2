<?php

namespace App\Modules\Attendance\Console;

use App\Modules\Attendance\Models\DailyAttendanceTrash;
use App\Modules\Core\Services\AuditService;
use Illuminate\Console\Command;

/** Deletes trash entries past their 90 days. Only this command purges. Running it twice finds nothing the second time. */
class PurgeTrashCommand extends Command
{
    protected $signature = 'attendance:purge-trash';

    protected $description = 'Delete cleared attendance registers kept longer than 90 days';

    public function handle(): int
    {
        $old = DailyAttendanceTrash::where('purge_after', '<', now())->get(['id', 'payload']);
        if ($old->isNotEmpty()) {
            DailyAttendanceTrash::whereIn('id', $old->pluck('id'))->delete();
            AuditService::log(null, 'attendance.trash_purged', DailyAttendanceTrash::class, 'purge',
                null, ['entries' => $old->count(), 'rows' => $old->sum(fn ($e) => count($e->payload))]);
        }
        $this->info("Purged {$old->count()} cleared register(s).");

        return self::SUCCESS;
    }
}
