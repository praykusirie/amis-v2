<?php

namespace App\Modules\Reporting\Jobs;

use App\Modules\Core\Services\AuditService;
use App\Modules\Reporting\Actions\CreateReportExportAction;
use App\Modules\Reporting\Models\ReportExport;
use App\Modules\Reporting\Support\ExportSummary;
use App\Modules\Reporting\Support\ExportWriter;
use App\Modules\Reporting\Support\ReportContext;
use App\Modules\Reporting\Support\ReportRegistry;
use App\Modules\Reporting\Support\ReportSpec;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * Writes one queued export to private storage. It checks the person's rights again, because they may have changed since the click.
 * Running it twice rewrites the same file, so a retry never leaves two copies.
 */
class GenerateReportExportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 240;

    public function __construct(private readonly int $exportId) {}

    public function handle(ReportRegistry $registry): void
    {
        $export = ReportExport::with('user')->findOrFail($this->exportId);
        if ($export->status === 'expired') {
            return;
        }
        $export->update(['status' => 'running', 'started_at' => now(), 'failure_code' => null]);

        try {
            $user = $export->user;
            $def = $registry->findByKey($export->report_key) ?? throw new AuthorizationException;
            Gate::forUser($user)->authorize('export', $def);
            $c = new ReportContext($user);
            $spec = ReportSpec::fromStored($def, $c, $export->spec);
            $def->authorize($c, $spec->filters);

            $source = $def->source($c, $spec);
            $disk = Storage::disk('private');
            $disk->makeDirectory('report-exports');
            $path = "report-exports/{$export->uuid}.{$export->format}";
            $rows = ExportWriter::write(
                $export->format, $spec->visibleColumns(), $source, ExportSummary::lines($def, $c, $spec, $source->meta()), $disk->path($path), $def->title(),
            );

            $export->update([
                'status' => 'ready', 'file_path' => $path, 'file_size' => $disk->size($path), 'row_count' => $rows,
                'finished_at' => now(), 'expires_at' => now()->addDays(CreateReportExportAction::KEEP_DAYS),
            ]);
            AuditService::log($user, 'report.export.ready', 'report_export', $export->id, null, ['report' => $export->report_key, 'format' => $export->format, 'rows' => $rows]);
        } catch (AuthorizationException|ValidationException|HttpException) {
            $this->fail($export, 'forbidden');
        } catch (Throwable $e) {
            report($e);
            $this->fail($export, 'error');
        }
    }

    public function failed(Throwable $e): void
    {
        if ($export = ReportExport::find($this->exportId)) {
            $this->fail($export, 'error');
        }
    }

    private function fail(ReportExport $export, string $code): void
    {
        $export->update(['status' => 'failed', 'failure_code' => $code, 'finished_at' => now()]);
        AuditService::log($export->user, 'report.export.failed', 'report_export', $export->id, null, ['report' => $export->report_key, 'code' => $code]);
    }
}
