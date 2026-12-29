<?php

namespace App\Modules\Reporting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Services\AuditService;
use App\Modules\Reporting\Models\ReportAsset;
use App\Modules\Reporting\Models\ReportCard;
use App\Modules\Reporting\Services\ParentReportCards;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** A guardian's published report cards (4d: signed expiring links arrive in 4e, the portal in Phase 7). Every card comes from ParentReportCards. */
class ParentReportCardController extends Controller
{
    use AuthorizesRequests;

    /** The guardian's children and their PUBLISHED cards, read only through ParentReportCards. No marks, comments or payload reach the page. */
    public function index(Request $request, ParentReportCards $cards): Response
    {
        $this->authorize('viewOwnChildren', ReportCard::class);
        $children = collect($cards->forGuardian($request->user()))->groupBy('student_id')->map(fn ($rows) => [
            'student_id' => $rows[0]['student_id'], 'name' => $rows[0]['student'],
            'cards' => $rows->map(fn (array $r) => ['uuid' => $r['uuid'], 'term' => $r['term'], 'published_on' => $r['published_on']])->values()->all(),
        ])->values()->all();

        return Inertia::render('parent/report-cards', ['children' => $children]);
    }

    public function pdf(Request $request, string $uuid, ParentReportCards $cards): StreamedResponse
    {
        $this->authorize('viewOwnChildren', ReportCard::class);
        $card = $cards->find($request->user(), $uuid);
        abort_if($card === null || ! Storage::disk(ReportAsset::DISK)->exists((string) $card->pdf_path), 404);

        AuditService::log($request->user(), 'report_card.parent_downloaded', ReportCard::class, $card->id, null, [
            'student_id' => $card->student_id, 'level_term_id' => $card->level_term_id, 'version' => $card->version,
        ]);

        return Storage::disk(ReportAsset::DISK)->download($card->pdf_path, 'report-card.pdf', ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
