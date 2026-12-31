<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Attendance\Support\HomeCards;
use App\Modules\Core\Support\LeadersDashboard;
use App\Modules\Core\Support\TeacherDashboard;
use App\Modules\Examinations\Support\PrintQueue;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The home page. Leaders and teachers get their own dashboards; office roles and parents keep the plain page until theirs exist. */
class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        // A print coordinator may also teach or lead, so every kind of home page carries their print cards.
        $printing = ['print_cards' => Inertia::defer(fn () => PrintQueue::homeCards($user), 'printing')];

        if (LeadersDashboard::applies($user)) {
            return Inertia::render('dashboard', [
                'kind' => 'leader',
                'leader' => Inertia::defer(fn () => app(LeadersDashboard::class)->for($user), 'leader'),
            ] + $printing);
        }

        if (TeacherDashboard::applies($user)) {
            return Inertia::render('dashboard', [
                'kind' => 'teacher',
                'teacher' => Inertia::defer(fn () => app(TeacherDashboard::class)->for($user), 'teacher'),
            ] + $printing);
        }

        return Inertia::render('dashboard', [
            'kind' => 'plain',
            'attendance_cards' => Inertia::defer(fn () => app(HomeCards::class)->for($user), 'attendance'),
        ] + $printing);
    }
}
