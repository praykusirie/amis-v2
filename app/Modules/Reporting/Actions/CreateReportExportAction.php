<?php

namespace App\Modules\Reporting\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use App\Modules\Reporting\Contracts\ReportDefinition;
use App\Modules\Reporting\Jobs\GenerateReportExportJob;
use App\Modules\Reporting\Models\ReportExport;
use App\Modules\Reporting\Support\ExportSummary;
use App\Modules\Reporting\Support\ReportContext;
use App\Modules\Reporting\Support\ReportSpec;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Decides how an export runs. Up to 1,000 rows (CSV, XLSX) it is streamed to the browser now; above that, and always for PDF,
 * a queued job writes a private file the person fetches from "My exports". Returns the queued row, or null when the caller streams.
 */
class CreateReportExportAction
{
    public const STREAM_LIMIT = 1000;

    public const PDF_MAX_ROWS = 500;

    public const PDF_MAX_COLUMNS = 12;

    public const KEEP_DAYS = 7;

    public function execute(User $actor, ReportDefinition $def, ReportContext $c, ReportSpec $spec, string $format): ?ReportExport
    {
        Gate::forUser($actor)->authorize('export', $def);

        if (! in_array($format, $def->formats(), true)) {
            throw ValidationException::withMessages(['format' => 'This report cannot be exported in that format.']);
        }
        $def->authorize($c, $spec->filters);
        if (($missing = $spec->missing($def->filters($c))) !== []) {
            throw ValidationException::withMessages(['report' => 'Choose '.implode(' and ', $missing).' first.']);
        }

        $source = $def->source($c, $spec);
        $total = $source->total();

        if ($format === 'pdf' && ($total > self::PDF_MAX_ROWS || count($spec->columns) > self::PDF_MAX_COLUMNS)) {
            throw ValidationException::withMessages(['format' => 'This is too large for a PDF. Narrow the filters, choose fewer columns, or export to Excel.']);
        }

        if ($format !== 'pdf' && $total <= self::STREAM_LIMIT) {
            AuditService::log($actor, 'report.exported', 'report', $def->key(), null, ExportSummary::audit($def, $c, $spec, $format, 'streamed', $total));

            return null;
        }

        $export = DB::transaction(function () use ($actor, $def, $c, $spec, $format, $total) {
            $export = ReportExport::create([
                'uuid' => (string) Str::uuid(),
                'user_id' => $actor->id,
                'report_key' => $def->key(),
                'format' => $format,
                'status' => 'queued',
                'spec' => $spec->toStored(),
                'row_count' => $total,
                'expires_at' => now()->addDays(self::KEEP_DAYS),
            ]);
            AuditService::log($actor, 'report.export.queued', 'report_export', $export->id, null, ExportSummary::audit($def, $c, $spec, $format, 'queued', $total));

            return $export;
        });

        GenerateReportExportJob::dispatch($export->id)->afterCommit();

        return $export;
    }
}
