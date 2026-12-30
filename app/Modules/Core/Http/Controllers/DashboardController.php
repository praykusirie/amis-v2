<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Attendance\Support\HomeCards;
use App\Modules\Core\Support\TeacherDashboard;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The home page. A teacher gets their own work; leaders and office roles keep the attendance cards until their own dashboards exist. */
class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();

        if (TeacherDashboard::applies($user)) {
            return Inertia::render('dashboard', [
                'kind' => 'teacher',
                'teacher' => Inertia::defer(fn () => app(TeacherDashboard::class)->for($user), 'teacher'),
            ]);
        }

        return Inertia::render('dashboard', [
            'kind' => 'plain',
            'attendance_cards' => Inertia::defer(fn () => app(HomeCards::class)->for($user), 'attendance'),
        ]);
    }
}
