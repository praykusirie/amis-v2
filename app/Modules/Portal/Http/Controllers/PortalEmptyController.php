<?php

namespace App\Modules\Portal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Portal\Support\PortalChild;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Exam timetable, fees and notices are honest empty states until their phases exist: no tables, no queries beyond the ownership check. */
class PortalEmptyController extends Controller
{
    public function exams(Request $request, string $id): Response
    {
        return $this->page($request, $id, 'portal/exams');
    }

    public function fees(Request $request, string $id): Response
    {
        return $this->page($request, $id, 'portal/fees');
    }

    public function notices(Request $request, string $id): Response
    {
        return $this->page($request, $id, 'portal/notices');
    }

    private function page(Request $request, string $id, string $component): Response
    {
        return Inertia::render($component, ['child' => PortalChild::resolve($request, $id), 'switcher' => PortalChild::switcher($request)]);
    }
}
