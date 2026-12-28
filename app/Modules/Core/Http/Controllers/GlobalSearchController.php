<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Core\Actions\GlobalSearchAction;
use App\Modules\Core\Http\Requests\GlobalSearchRequest;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use Illuminate\Http\JsonResponse;

class GlobalSearchController extends Controller
{
    /** Each group is shown only if the viewer may open that list; the action then applies the list's own scoping. */
    public function index(GlobalSearchRequest $request, GlobalSearchAction $search): JsonResponse
    {
        $user = $request->user();
        $staffFull = $user->can('viewAny', User::class);

        return response()->json($search->execute(
            $user,
            (string) $request->validated('q', ''),
            students: $user->can('viewAny', Student::class),
            staff: $staffFull || $user->can('viewLimitedAny', User::class),
            staffFull: $staffFull,
            classes: $user->can('viewAny', SchoolClass::class),
        ));
    }
}
