<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Actions\ApproveLeaveRequestAction;
use App\Modules\Core\Actions\RejectLeaveRequestAction;
use App\Modules\Core\Actions\SubmitLeaveRequestAction;
use App\Modules\Core\Http\Requests\ReviewLeaveRequestRequest;
use App\Modules\Core\Http\Requests\StoreLeaveRequestRequest;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\StudentLeaveRequest;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class StudentLeaveRequestController extends Controller
{
    use AuthorizesRequests;

    public function index(): Response
    {
        $this->authorize('viewAny', StudentLeaveRequest::class);

        $pending = StudentLeaveRequest::with(['student', 'requester', 'schoolClass.yearGroup.section'])
            ->where('status', 'pending')
            ->orderBy('created_at')
            ->get();

        return Inertia::render('students/leave-requests', [
            'requests' => $pending,
        ]);
    }

    public function store(StoreLeaveRequestRequest $request, Student $student, SubmitLeaveRequestAction $action): RedirectResponse
    {
        try {
            $action->execute($student, $request->validated(), $request->user());
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['leave' => $e->getMessage()]);
        }

        return to_route('students.show', $student)->with('message', 'Leave request submitted.');
    }

    public function approve(ReviewLeaveRequestRequest $request, StudentLeaveRequest $leaveRequest, ApproveLeaveRequestAction $action): RedirectResponse
    {
        try {
            $action->execute($leaveRequest, $request->validated('review_note'), $request->user());
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['leave' => $e->getMessage()]);
        }

        return to_route('students.leave-requests.index')->with('message', 'Leave request approved.');
    }

    public function reject(ReviewLeaveRequestRequest $request, StudentLeaveRequest $leaveRequest, RejectLeaveRequestAction $action): RedirectResponse
    {
        $validated = $request->validated();

        if (empty($validated['review_note'])) {
            return redirect()->back()->withErrors(['review_note' => 'A reason is required when rejecting.']);
        }

        try {
            $action->execute($leaveRequest, $validated['review_note'], $request->user());
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['leave' => $e->getMessage()]);
        }

        return to_route('students.leave-requests.index')->with('message', 'Leave request rejected.');
    }
}
