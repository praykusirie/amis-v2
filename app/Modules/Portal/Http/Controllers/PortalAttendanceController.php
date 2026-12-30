<?php

namespace App\Modules\Portal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Attendance\Support\PortalAttendance;
use App\Modules\Portal\Support\PortalChild;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** A child's live register: date and status only, through PortalAttendance. Bad `term` or `page` values are a 404, never a guess. */
class PortalAttendanceController extends Controller
{
    public function __invoke(Request $request, string $id, PortalAttendance $attendance): Response
    {
        $child = PortalChild::resolve($request, $id);
        $user = $request->user();

        $terms = $attendance->terms($user, $child['id']);
        $term = $request->query('term');
        $page = $request->query('page', '1');
        abort_unless(is_string($page) && ctype_digit($page) && (int) $page >= 1 && (int) $page <= PortalAttendance::MAX_PAGE, 404);
        abort_unless($term === null || (is_string($term) && ctype_digit($term) && in_array((int) $term, array_column($terms, 'id'), true)), 404);

        $selected = $term === null ? ($terms[0]['id'] ?? null) : (int) $term;
        $data = $selected === null ? null : $attendance->term($user, $child['id'], $selected, (int) $page);

        return Inertia::render('portal/attendance', [
            'child' => $child, 'switcher' => PortalChild::switcher($request),
            'terms' => $terms, 'term' => $selected, 'page' => (int) $page,
            'summary' => $data['summary'] ?? null, 'days' => $data['days'] ?? [], 'more' => $data['more'] ?? false,
        ]);
    }
}
