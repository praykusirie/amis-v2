<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Attendance\Actions\ClearRegisterAction;
use App\Modules\Attendance\Actions\SaveRegisterAction;
use App\Modules\Attendance\Http\Requests\ClearRegisterRequest;
use App\Modules\Attendance\Http\Requests\RegisterIndexRequest;
use App\Modules\Attendance\Http\Requests\SaveRegisterRequest;
use App\Modules\Attendance\Models\DailyAttendance;
use App\Modules\Attendance\Support\RegisterPage;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;

class RegisterController extends Controller
{
    use AuthorizesRequests;

    public function index(RegisterIndexRequest $request, RegisterPage $page): Response
    {
        $this->authorize('viewAny', DailyAttendance::class);
        $v = $request->validated();

        return Inertia::render('attendance/register/index', $page->build($request->user(), $v['class_id'] ?? null, $v['date'] ?? null));
    }

    public function store(SaveRegisterRequest $request, SaveRegisterAction $action): JsonResponse
    {
        return response()->json($action->execute($request->validated(), $request->user()));
    }

    public function clear(ClearRegisterRequest $request, ClearRegisterAction $action): JsonResponse
    {
        return response()->json($action->execute($request->validated(), $request->user()));
    }
}
