<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Actions\SaveSchoolProfileAction;
use App\Modules\Core\Http\Requests\SaveSchoolProfileRequest;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Support\SchoolProfile;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SchoolProfileController extends Controller
{
    use AuthorizesRequests;

    public function show(Request $request): Response
    {
        $this->authorize('viewAny', Section::class);

        return Inertia::render('core/school-setup/profile', [
            'profile' => SchoolProfile::all(),
            'canManage' => $request->user()->can('update', Setting::class),
            'canOpenBranding' => $request->user()->can('reports.generate') || $request->user()->can('reports.templates.manage'),
        ]);
    }

    public function update(SaveSchoolProfileRequest $request, SaveSchoolProfileAction $save): RedirectResponse
    {
        $save->execute($request->validated(), $request->user());

        return redirect()->route('school-setup.profile')->with('message', 'School profile saved.');
    }
}
