<?php

namespace App\Modules\Portal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Portal\Support\PortalChild;
use App\Modules\Portal\Support\PortalHomework;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** A child's homework and worksheets, read only, through PortalHomework. */
class PortalHomeworkController extends Controller
{
    public function __invoke(Request $request, string $id, PortalHomework $homework): Response
    {
        $child = PortalChild::resolve($request, $id);

        return Inertia::render('portal/homework', [
            'child' => $child, 'switcher' => PortalChild::switcher($request), 'posts' => $homework->forChild($child['id']),
        ]);
    }
}
