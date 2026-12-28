<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Actions\GetSchoolSetupOverviewAction;
use App\Modules\Core\Models\Section;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SchoolSetupController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request, GetSchoolSetupOverviewAction $overview): Response
    {
        $this->authorize('viewAny', Section::class);

        return Inertia::render('core/school-setup/index', [
            ...$overview->execute($request->user()),
            'canManageSections' => $request->user()->can('sections.manage'),
            'canManageClasses' => $request->user()->can('classes.manage'),
            'canManageYears' => $request->user()->can('academic_years.manage'),
        ]);
    }
}
