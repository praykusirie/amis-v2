<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Attendance\Actions\SaveTermTotalsAction;
use App\Modules\Attendance\Actions\SyncTermTotalsAction;
use App\Modules\Attendance\Http\Requests\SaveTermTotalsRequest;
use App\Modules\Attendance\Http\Requests\SyncSectionTermTotalsRequest;
use App\Modules\Attendance\Http\Requests\SyncTermTotalsRequest;
use App\Modules\Attendance\Http\Requests\TermTotalsIndexRequest;
use App\Modules\Attendance\Jobs\SyncSectionTermTotalsJob;
use App\Modules\Attendance\Models\ReportAttendance;
use App\Modules\Attendance\Support\TermTotalsPage;
use App\Modules\Core\Models\Section;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class TermTotalsController extends Controller
{
    use AuthorizesRequests;

    public function index(TermTotalsIndexRequest $request, TermTotalsPage $page): Response
    {
        $this->authorize('viewAny', ReportAttendance::class);
        $v = $request->validated();

        return Inertia::render('attendance/term-totals/index', $page->build($request->user(), $v['class_id'] ?? null, $v['term_id'] ?? null));
    }

    public function sync(SyncTermTotalsRequest $request, SyncTermTotalsAction $action): RedirectResponse
    {
        $v = $request->validated();
        $r = $action->execute((int) $v['class_id'], (int) $v['term_id'], $request->user());

        return back()->with('status', $r['written'] === 0
            ? 'Term totals were already up to date.'
            : "Term totals synced: {$r['written']} ".($r['written'] === 1 ? 'number' : 'numbers').' written'.($r['kept'] > 0 ? ", {$r['kept']} typed or imported kept as they are." : '.'));
    }

    public function syncSection(SyncSectionTermTotalsRequest $request): RedirectResponse
    {
        $v = $request->validated();
        $this->authorize('syncSection', [ReportAttendance::class, Section::findOrFail((int) $v['section_id'])]);
        SyncSectionTermTotalsJob::dispatch($request->user()->id, (int) $v['section_id'], (int) $v['term_id']);

        return back()->with('status', 'The whole section is being synced in the background. Reload this page in a minute to see the numbers.');
    }

    public function update(SaveTermTotalsRequest $request, SaveTermTotalsAction $action): RedirectResponse
    {
        $action->execute($request->validated(), $request->user());

        return back()->with('status', 'Term totals saved.');
    }
}
