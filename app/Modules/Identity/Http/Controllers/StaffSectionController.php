<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Actions\AssignSectionAction;
use App\Modules\Identity\Http\Requests\UpdateStaffSectionsRequest;
use Illuminate\Http\RedirectResponse;

class StaffSectionController extends Controller
{
    public function update(UpdateStaffSectionsRequest $request, User $staff): RedirectResponse
    {
        try {
            (new AssignSectionAction)->execute(
                $request->user(), $staff, $request->validated('section_ids'), $request->validated('reason'), $request->validated('version'),
            );
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['sections' => $e->getMessage()]);
        }

        return back()->with('message', 'Sections updated.');
    }
}
