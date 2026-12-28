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
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StudentLeaveRequestController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', StudentLeaveRequest::class);

        // Whitelisted status; anything else means the default (pending).
        $status = (string) $request->query('status', 'pending');
        $status = in_array($status, ['pending', 'approved', 'rejected', 'all'], true) ? $status : 'pending';

        $query = StudentLeaveRequest::with(['student', 'requester', 'reviewer', 'schoolClass.yearGroup.section'])
            ->visibleTo($request->user());

        if ($status !== 'all') {
            $query->where('status', $status);
        }

        // Oldest pending first (work queue); decided requests newest first (history).
        $query->orderBy('created_at', $status === 'pending' ? 'asc' : 'desc')->orderBy('id');

        // Counts follow the same visibility as the list, so a chip never shows a number the viewer cannot open.
        $counts = collect(['pending', 'approved', 'rejected'])
            ->mapWithKeys(fn (string $s) => [$s => StudentLeaveRequest::query()->visibleTo($request->user())->where('status', $s)->count()]);

        return Inertia::render('students/leave-requests', [
            'requests' => $query->paginate(30)->withQueryString(),
            'filters' => ['status' => $status],
            'counts' => [...$counts->all(), 'all' => $counts->sum()],
        ]);
    }

    public function store(StoreLeaveRequestRequest $request, Student $student, SubmitLeaveRequestAction $action): RedirectResponse
    {
        try {
            $action->execute($student, $request->validated(), $request->user());
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['leave' => $e->getMessage()]);
        }

        return to_route('students.show', $student)->with('message', 'Withdrawal request submitted.');
    }

    public function approve(ReviewLeaveRequestRequest $request, StudentLeaveRequest $leaveRequest, ApproveLeaveRequestAction $action): RedirectResponse
    {
        try {
            $action->execute($leaveRequest, $request->validated('review_note'), $request->user());
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['leave' => $e->getMessage()]);
        }

        return to_route('students.leave-requests.index')->with('message', 'Withdrawal request approved.');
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

        return to_route('students.leave-requests.index')->with('message', 'Withdrawal request rejected.');
    }
}
