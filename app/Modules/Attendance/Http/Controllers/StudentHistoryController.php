<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Attendance\Http\Requests\StudentHistoryRequest;
use App\Modules\Attendance\Models\DailyAttendance;
use App\Modules\Attendance\Support\StudentHistory;
use App\Modules\Core\Models\Student;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;

class StudentHistoryController extends Controller
{
    use AuthorizesRequests;

    public function show(StudentHistoryRequest $request, Student $student, StudentHistory $history): JsonResponse
    {
        $this->authorize('viewHistory', [DailyAttendance::class, $student]);

        return response()->json($history->page($request->user(), $student, (int) ($request->validated()['page'] ?? 1)));
    }
}
