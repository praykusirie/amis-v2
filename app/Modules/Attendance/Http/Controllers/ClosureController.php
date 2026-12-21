<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Attendance\Actions\DeleteClosureAction;
use App\Modules\Attendance\Actions\StoreClosureAction;
use App\Modules\Attendance\Http\Requests\StoreClosureRequest;
use App\Modules\Attendance\Models\SchoolClosure;
use App\Modules\Attendance\Support\AttendanceAccess;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ClosureController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', SchoolClosure::class);

        return Inertia::render('attendance/closures/index', [
            'closures' => SchoolClosure::orderByDesc('start_date')->limit(200)->get(['id', 'start_date', 'end_date', 'reason']),
            'can_manage' => (new AttendanceAccess($request->user()))->canManageClosures(),
        ]);
    }

    public function store(StoreClosureRequest $request, StoreClosureAction $action): RedirectResponse
    {
        $action->execute($request->validated(), $request->user());

        return back()->with('status', 'School closure added.');
    }

    public function destroy(Request $request, SchoolClosure $closure, DeleteClosureAction $action): RedirectResponse
    {
        $action->execute($closure, $request->user());

        return back()->with('status', 'School closure removed.');
    }
}
