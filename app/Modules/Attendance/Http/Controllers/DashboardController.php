<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Attendance\Http\Requests\DashboardRequest;
use App\Modules\Attendance\Models\DailyAttendance;
use App\Modules\Attendance\Support\DashboardPage;
use App\Modules\Attendance\Support\SchoolCalendar;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    use AuthorizesRequests;

    public function index(DashboardRequest $request, DashboardPage $page): Response
    {
        $this->authorize('viewAny', DailyAttendance::class);
        $user = $request->user();
        $v = $request->validated();
        $today = SchoolCalendar::today();
        $view = $v['view'] ?? 'day';
        $date = min($v['date'] ?? $today, $today);

        return Inertia::render('attendance/dashboard/index', [
            'view' => $view,
            'date' => $date,
            'today' => $today,
            'period' => DashboardPage::period($view, $date),
            'snapshot' => Inertia::defer(fn () => $page->snapshot($user, $view, $date), 'snapshot'),
            'alerts' => Inertia::defer(fn () => $page->alerts($user), 'alerts'),
        ]);
    }
}
