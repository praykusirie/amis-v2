<?php

namespace App\Modules\Reporting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Assessment\Support\EntryKinds;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Section;
use App\Modules\Reporting\Actions\SetReportCardTermAction;
use App\Modules\Reporting\Http\Requests\SetReportCardTermRequest;
use Illuminate\Http\RedirectResponse;
use InvalidArgumentException;

class ReportCardTermController extends Controller
{
    public function update(SetReportCardTermRequest $request, SetReportCardTermAction $action): RedirectResponse
    {
        $section = Section::findOrFail($request->validated('section_id'));
        $levelTerm = LevelTerm::where('term_id', $request->validated('term_id'))->where('level', EntryKinds::level($section->code))->first();
        abort_if($levelTerm === null, 404);

        try {
            $action->execute($request->user(), $levelTerm, $section, $request->validated('mode'), $request->validated('reason'));
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['reason' => $e->getMessage()]);
        }

        return back()->with('message', $request->validated('mode') === 'open' ? 'Cards are open for this term.' : 'Cards are closed for this term.');
    }
}
