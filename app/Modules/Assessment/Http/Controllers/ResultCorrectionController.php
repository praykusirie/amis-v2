<?php

namespace App\Modules\Assessment\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Assessment\Actions\CorrectResultAction;
use App\Modules\Assessment\Http\Requests\CorrectResultRequest;
use App\Modules\Assessment\Models\ResultCorrection;
use App\Modules\Assessment\Services\MarkConflictException;
use App\Modules\Assessment\Support\CorrectionScreen;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ResultCorrectionController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request, CorrectionScreen $screen): Response
    {
        $this->authorize('viewAny', ResultCorrection::class);

        return Inertia::render('assessment/corrections/index', $screen->build(
            $request->user(),
            $request->filled('level_term') ? $request->integer('level_term') : null,
            trim((string) $request->query('q', '')),
            $request->filled('student') ? $request->integer('student') : null,
            $request->filled('subject') ? $request->integer('subject') : null,
        ));
    }

    public function store(CorrectResultRequest $request, CorrectResultAction $action): RedirectResponse
    {
        try {
            $snapshot = $action->execute($request->validated(), $request->user());
        } catch (MarkConflictException) {
            return back()->withErrors(['cells' => 'Someone changed these marks since you opened them. The current marks are shown; check them and send again.']);
        }

        return back()->with('message', $snapshot === null ? 'Nothing to change: those marks are already saved.' : "Correction saved as version {$snapshot->snapshot_version}.");
    }
}
