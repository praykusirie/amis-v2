<?php

namespace App\Modules\Portal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Support\OwnChildren;
use App\Modules\Portal\Support\PortalChild;
use App\Modules\Reporting\Services\ParentReportCards;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The family overview: one card per child, nothing but name, class, section, photo and how many report cards are published. */
class PortalHomeController extends Controller
{
    public function __invoke(Request $request, ParentReportCards $cards): Response
    {
        $counts = collect($cards->forGuardian($request->user()))->countBy('student_id');

        return Inertia::render('portal/home', [
            'children' => array_map(fn (array $c) => [
                'id' => $c['id'], 'name' => $c['name'], 'class' => $c['class'], 'section' => $c['section'], 'has_photo' => $c['has_photo'],
                'cards' => (int) ($counts[$c['id']] ?? 0),
            ], OwnChildren::forUser($request->user())->all()),
            'switcher' => PortalChild::switcher($request),
        ]);
    }
}
