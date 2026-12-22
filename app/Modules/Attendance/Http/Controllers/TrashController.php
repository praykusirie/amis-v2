<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Attendance\Actions\RestoreRegisterAction;
use App\Modules\Attendance\Http\Requests\RestoreRegisterRequest;
use App\Modules\Attendance\Models\DailyAttendanceTrash;
use Illuminate\Http\RedirectResponse;

class TrashController extends Controller
{
    public function restore(RestoreRegisterRequest $request, DailyAttendanceTrash $trash, RestoreRegisterAction $action): RedirectResponse
    {
        $out = $action->execute($trash, $request->user());

        return back()->with('status', "Attendance restored for {$out['restored']} ".($out['restored'] === 1 ? 'pupil.' : 'pupils.'));
    }
}
