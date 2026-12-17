<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Actions\CloseEditWindowAction;
use App\Modules\Core\Actions\CloseTermAction;
use App\Modules\Core\Actions\OpenEditWindowAction;
use App\Modules\Core\Actions\OpenTermAction;
use App\Modules\Core\Actions\ReleaseResultsAction;
use App\Modules\Core\Actions\SetAssessmentPeriodAction;
use App\Modules\Core\Actions\SwitchCurrentTermAction;
use App\Modules\Core\Actions\UnreleaseResultsAction;
use App\Modules\Core\Http\Requests\LevelTermActionRequest;
use App\Modules\Core\Http\Requests\SetAssessmentPeriodRequest;
use App\Modules\Core\Models\LevelTerm;
use Illuminate\Http\RedirectResponse;

class LevelTermController extends Controller
{
    public function open(LevelTermActionRequest $request, LevelTerm $levelTerm, OpenTermAction $action): RedirectResponse
    {
        try {
            $action->execute($levelTerm, $request->user());
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['level_term' => $e->getMessage()]);
        }

        return back()->with('message', 'Term reopened.');
    }

    public function close(LevelTermActionRequest $request, LevelTerm $levelTerm, CloseTermAction $action): RedirectResponse
    {
        try {
            $action->execute($levelTerm, $request->user());
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['level_term' => $e->getMessage()]);
        }

        return back()->with('message', 'Term closed.');
    }

    public function switchCurrent(LevelTermActionRequest $request, LevelTerm $levelTerm, SwitchCurrentTermAction $action): RedirectResponse
    {
        try {
            $action->execute($levelTerm, $request->user());
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['level_term' => $e->getMessage()]);
        }

        $levelTerm->loadMissing('term');

        return back()->with('message', "{$levelTerm->term->name} is now the current term for ".ucfirst($levelTerm->level).'.');
    }

    public function releaseResults(LevelTermActionRequest $request, LevelTerm $levelTerm, ReleaseResultsAction $action): RedirectResponse
    {
        try {
            $action->execute($levelTerm, $request->user());
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['level_term' => $e->getMessage()]);
        }

        return back();
    }

    public function unreleaseResults(LevelTermActionRequest $request, LevelTerm $levelTerm, UnreleaseResultsAction $action): RedirectResponse
    {
        try {
            $action->execute($levelTerm, $request->user());
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['level_term' => $e->getMessage()]);
        }

        return back();
    }

    public function openEditWindow(LevelTermActionRequest $request, LevelTerm $levelTerm, OpenEditWindowAction $action): RedirectResponse
    {
        try {
            $action->execute($levelTerm, (int) $request->validated('minutes'), $request->user());
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['minutes' => $e->getMessage()]);
        }

        return back()->with('message', 'Edit window opened.');
    }

    public function closeEditWindow(LevelTermActionRequest $request, LevelTerm $levelTerm, CloseEditWindowAction $action): RedirectResponse
    {
        try {
            $action->execute($levelTerm, $request->user());
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['level_term' => $e->getMessage()]);
        }

        return back()->with('message', 'Edit window closed.');
    }

    public function setAssessmentPeriod(SetAssessmentPeriodRequest $request, LevelTerm $levelTerm, SetAssessmentPeriodAction $action): RedirectResponse
    {
        $action->execute($levelTerm, $request->validated('period'), $request->user());

        return back()->with('message', 'Assessment period saved.');
    }
}
