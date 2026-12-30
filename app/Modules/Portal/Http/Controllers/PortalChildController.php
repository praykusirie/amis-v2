<?php

namespace App\Modules\Portal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Portal\Support\PortalChild;
use App\Modules\Portal\Support\PortalHomework;
use App\Modules\Reporting\Services\ParentReportCards;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/** One child: overview and the report cards tab. Cards come only from ParentReportCards (published or sent, newest version, fee hold applied). */
class PortalChildController extends Controller
{
    public function show(Request $request, string $id, ParentReportCards $cards, PortalHomework $homework): Response
    {
        $child = PortalChild::resolve($request, $id);

        return Inertia::render('portal/child', [
            'child' => $child, 'switcher' => PortalChild::switcher($request),
            'cards' => $this->cardsOf($request, $cards, $child['id'])->count(),
            'homework' => $homework->summary($child['id']),
        ]);
    }

    public function reports(Request $request, string $id, ParentReportCards $cards): Response
    {
        $child = PortalChild::resolve($request, $id);

        return Inertia::render('portal/report-cards', [
            'child' => $child, 'switcher' => PortalChild::switcher($request),
            'cards' => $this->cardsOf($request, $cards, $child['id'])->map(fn (array $r) => ['uuid' => $r['uuid'], 'term' => $r['term'], 'published_on' => $r['published_on']])->values()->all(),
        ]);
    }

    /** @return Collection<int, array{uuid: string, student_id: int, student: string, level_term_id: int, term: string, published_on: string}> */
    private function cardsOf(Request $request, ParentReportCards $cards, int $studentId)
    {
        return collect($cards->forGuardian($request->user()))->where('student_id', $studentId)->values();
    }
}
