<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Core\Actions\AssignClassStaffAction;
use App\Modules\Core\Actions\RemoveClassStaffAction;
use App\Modules\Core\Http\Requests\AssignClassStaffRequest;
use App\Modules\Core\Models\ClassStaff;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\YearGroup;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ClassStaffController extends Controller
{
    use AuthorizesRequests;

    /** Overview: list all accessible classes with their class-staff counts. */
    public function overview(Request $request): Response
    {
        $this->authorize('viewAny', ClassStaff::class);

        $user = $request->user();
        $query = SchoolClass::with(['yearGroup.section', 'classStaff.user'])->orderBy('year_group_id');

        if (! $user->hasRole(['super_admin', 'admin'])) {
            $sectionIds = $user->sections()->pluck('sections.id');
            $yearGroupIds = YearGroup::whereIn('section_id', $sectionIds)->pluck('id');
            $query->whereIn('year_group_id', $yearGroupIds);
        }

        return Inertia::render('teaching/class-staff/overview', [
            'classes' => $query->get()->map(fn ($c) => array_merge($c->toArray(), ['display_name' => $c->display_name])),
            'canAssign' => $user->can('homeroom.assign'),
        ]);
    }

    public function index(SchoolClass $schoolClass): Response
    {
        $this->authorize('viewClass', [ClassStaff::class, $schoolClass]);

        $staff = ClassStaff::with('user')
            ->where('class_id', $schoolClass->id)
            ->get();

        $teachers = User::whereHas('roles', fn ($q) => $q->whereNotIn('name', ['parent']))
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        return Inertia::render('teaching/class-staff/index', [
            'schoolClass' => $schoolClass->load('yearGroup.section'),
            'staff' => $staff,
            'teachers' => $teachers,
            'canAssign' => request()->user()->can('homeroom.assign'),
        ]);
    }

    public function store(
        AssignClassStaffRequest $request,
        SchoolClass $schoolClass,
        AssignClassStaffAction $action,
    ): RedirectResponse {
        $teacher = User::findOrFail($request->validated()['user_id']);

        try {
            $action->execute($request->user(), $schoolClass, $teacher, $request->validated()['role']);
        } catch (\InvalidArgumentException|AuthorizationException $e) {
            return redirect()->back()->withErrors(['staff' => $e->getMessage()]);
        }

        return redirect()->back()->with('message', 'Staff assigned.');
    }

    public function destroy(
        SchoolClass $schoolClass,
        ClassStaff $classStaff,
        RemoveClassStaffAction $action,
    ): RedirectResponse {
        try {
            $action->execute(request()->user(), $classStaff);
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['staff' => $e->getMessage()]);
        }

        return redirect()->back()->with('message', 'Staff removed.');
    }
}
