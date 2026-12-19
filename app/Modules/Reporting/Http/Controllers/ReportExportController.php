<?php

namespace App\Modules\Reporting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Services\AuditService;
use App\Modules\Reporting\Actions\CreateReportExportAction;
use App\Modules\Reporting\Http\Requests\StoreReportExportRequest;
use App\Modules\Reporting\Models\ReportExport;
use App\Modules\Reporting\Support\ExportSummary;
use App\Modules\Reporting\Support\ExportWriter;
use App\Modules\Reporting\Support\ReportContext;
use App\Modules\Reporting\Support\ReportRegistry;
use App\Modules\Reporting\Support\ReportSpec;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportExportController extends Controller
{
    use AuthorizesRequests;

    private const MIME = ['csv' => 'text/csv; charset=UTF-8', 'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'pdf' => 'application/pdf'];

    private const FAILURES = [
        'forbidden' => 'You no longer have access to export this report.',
        'error' => 'The export could not be completed. Try again, or narrow the filters.',
    ];

    public function __construct(private readonly ReportRegistry $registry) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', ReportExport::class);

        $exports = ReportExport::where('user_id', $request->user()->id)->latest('id')->limit(50)->get()->map(fn (ReportExport $e) => [
            'id' => $e->uuid,
            'title' => $this->registry->findByKey($e->report_key)?->title() ?? $e->report_key,
            'format' => $e->format,
            'status' => $e->status === 'ready' && ! $e->expires_at->isFuture() ? 'expired' : $e->status,
            'rows' => $e->row_count,
            'created_at' => $e->created_at?->toIso8601String(),
            'expires_at' => $e->expires_at->toIso8601String(),
            'message' => $e->failure_code === null ? null : (self::FAILURES[$e->failure_code] ?? self::FAILURES['error']),
            // A fresh link each time the page is built: it opens for ten minutes, then the person comes back here for another.
            'download_url' => $e->isDownloadable() ? URL::temporarySignedRoute('reports.exports.download', now()->addMinutes(10), ['export' => $e->uuid]) : null,
        ])->all();

        return Inertia::render('reports/exports', ['exports' => $exports]);
    }

    /** Streams small exports now; larger ones (and every PDF) are queued and the person is sent to "My exports". */
    public function store(StoreReportExportRequest $request, CreateReportExportAction $action, string $group, string $report): StreamedResponse|RedirectResponse
    {
        $def = $this->registry->find($group, $report);
        abort_if($def === null, 404);

        $c = new ReportContext($request->user());
        $spec = ReportSpec::parse($def, $c, $request->except(['format']), strict: true);
        $format = (string) $request->validated('format');
        $queued = $action->execute($request->user(), $def, $c, $spec, $format);

        if ($queued !== null) {
            return redirect()->route('reports.exports.index')->with('status', 'Your export is being prepared. It will appear here when it is ready.');
        }

        $source = $def->source($c, $spec);
        $name = Str::slug($def->title()).'-'.now('Africa/Dar_es_Salaam')->format('Y-m-d').'.'.$format;

        return response()->streamDownload(
            fn () => ExportWriter::write($format, $spec->visibleColumns(), $source, ExportSummary::lines($def, $c, $spec, $source->meta()), 'php://output', $def->title()),
            $name,
            ['Content-Type' => self::MIME[$format], 'Cache-Control' => 'no-store'],
        );
    }

    public function download(Request $request, ReportExport $export): StreamedResponse
    {
        $this->authorize('download', $export);
        abort_unless($export->isDownloadable() && Storage::disk('private')->exists((string) $export->file_path), 410);

        $export->increment('download_count');
        $export->update(['last_downloaded_at' => now()]);
        AuditService::log($request->user(), 'report.export.downloaded', 'report_export', $export->id, null, ['report' => $export->report_key, 'format' => $export->format]);

        $def = $this->registry->findByKey($export->report_key);
        $name = Str::slug($def?->title() ?? $export->report_key).'-'.$export->created_at?->timezone('Africa/Dar_es_Salaam')->format('Y-m-d').'.'.$export->format;

        return Storage::disk('private')->download((string) $export->file_path, $name, ['Content-Type' => self::MIME[$export->format], 'Cache-Control' => 'no-store']);
    }

    public function destroy(Request $request, ReportExport $export): RedirectResponse
    {
        $this->authorize('delete', $export);

        if ($export->file_path !== null) {
            Storage::disk('private')->delete($export->file_path);
        }
        $export->update(['status' => 'expired', 'file_path' => null]);
        AuditService::log($request->user(), 'report.export.deleted', 'report_export', $export->id, null, ['report' => $export->report_key]);

        return redirect()->route('reports.exports.index')->with('status', 'Export removed.');
    }
}
