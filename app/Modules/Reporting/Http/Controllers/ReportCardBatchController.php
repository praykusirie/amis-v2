<?php

namespace App\Modules\Reporting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Assessment\Support\EntryKinds;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Services\AuditService;
use App\Modules\Reporting\Actions\RetryFailedCardsAction;
use App\Modules\Reporting\Actions\StartClassBatchAction;
use App\Modules\Reporting\Actions\StartSectionBatchesAction;
use App\Modules\Reporting\Http\Requests\StartReportCardBatchRequest;
use App\Modules\Reporting\Models\ReportAsset;
use App\Modules\Reporting\Models\ReportCardBatch;
use App\Modules\Reporting\Support\CardException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Class and section runs of report cards: start, retry the failed ones, download the zip. Logic is in the actions; access is the policies. */
class ReportCardBatchController extends Controller
{
    use AuthorizesRequests;

    public function store(StartReportCardBatchRequest $request, StartClassBatchAction $class, StartSectionBatchesAction $section): RedirectResponse
    {
        $schoolClass = SchoolClass::with('yearGroup.section')->findOrFail($request->validated('class_id'));
        $term = Term::findOrFail($request->validated('term_id'));
        $levelTerm = LevelTerm::where('term_id', $term->id)->where('level', EntryKinds::level($schoolClass->yearGroup->section->code))->first();
        abort_if($levelTerm === null, 403);
        $back = ['class_id' => $schoolClass->id, 'term_id' => $term->id];

        try {
            if ($request->validated('scope') === 'section') {
                $count = collect($section->execute($request->user(), $schoolClass->yearGroup->section, $levelTerm))->filter(fn ($b) => $b->wasRecentlyCreated)->count();

                return redirect()->route('reports.cards.index', $back)->with('message', $count === 0 ? 'Every class of the section already has a run going.' : "Card runs queued for {$count} classes.");
            }
            $class->execute($request->user(), $schoolClass, $levelTerm);
        } catch (CardException $e) {
            return redirect()->route('reports.cards.index', $back)->withErrors(['batch' => $e->getMessage()]);
        }

        return redirect()->route('reports.cards.index', $back)->with('message', 'The cards are being made. You may leave this page.');
    }

    public function retry(ReportCardBatch $batch, RetryFailedCardsAction $action, Request $request): RedirectResponse
    {
        $back = ['class_id' => $batch->class_id, 'term_id' => $batch->levelTerm->term_id];
        try {
            $action->execute($batch, $request->user());
        } catch (InvalidArgumentException $e) {
            return redirect()->route('reports.cards.index', $back)->withErrors(['batch' => $e->getMessage()]);
        }

        return redirect()->route('reports.cards.index', $back)->with('message', 'The failed cards are being made again.');
    }

    public function zip(ReportCardBatch $batch, Request $request): StreamedResponse
    {
        $this->authorize('download', $batch);
        abort_unless($batch->zipAvailable() && Storage::disk(ReportAsset::DISK)->exists((string) $batch->zip_path), 410, 'This zip has expired. Make the cards again.');

        AuditService::log($request->user(), 'report_card.zip_downloaded', ReportCardBatch::class, $batch->id, null, [
            'class_id' => $batch->class_id, 'level_term_id' => $batch->level_term_id, 'files' => $batch->zip_files,
        ]);

        return Storage::disk(ReportAsset::DISK)->download((string) $batch->zip_path, 'report-cards-'.substr($batch->uuid, 0, 8).'.zip', ['Cache-Control' => 'private, no-store']);
    }
}
