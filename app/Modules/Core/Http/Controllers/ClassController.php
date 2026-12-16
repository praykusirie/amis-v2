<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Actions\DeleteClassAction;
use App\Modules\Core\Actions\StoreClassAction;
use App\Modules\Core\Actions\UpdateClassAction;
use App\Modules\Core\Http\Requests\StoreClassRequest;
use App\Modules\Core\Http\Requests\UpdateClassRequest;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\YearGroup;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class ClassController extends Controller
{
    use AuthorizesRequests;

    public function index(): Response
    {
        $this->authorize('viewAny', SchoolClass::class);

        $user = request()->user();
        $query = SchoolClass::with('yearGroup.section')
            ->orderBy('year_group_id')
            ->orderBy('stream');

        if (! $user->hasRole(['super_admin', 'admin'])) {
            $sectionIds = $user->scopedSections()->pluck('sections.id');
            $yearGroupIds = YearGroup::whereIn('section_id', $sectionIds)->pluck('id');
            $query->whereIn('year_group_id', $yearGroupIds);
        }

        $query->inSection(request()->integer('section_id'));

        return Inertia::render('core/classes/index', [
            'sections' => Section::visibleTo($user)->orderBy('sort_order')->get(['id', 'name']),
            'filters' => ['section_id' => request()->integer('section_id') ?: null],
            'classes' => $query->get()->map(fn ($c) => array_merge($c->toArray(), ['display_name' => $c->display_name])),
            'canManage' => $user->can('classes.manage'),
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', SchoolClass::class);

        $user = request()->user();
        $query = YearGroup::with('section')->orderBy('section_id')->orderBy('sort_order');

        if (! $user->hasRole(['super_admin', 'admin'])) {
            $sectionIds = $user->scopedSections()->pluck('sections.id');
            $query->whereIn('section_id', $sectionIds);
        }

        return Inertia::render('core/classes/create', [
            'yearGroups' => $query->get(),
        ]);
    }

    public function store(StoreClassRequest $request, StoreClassAction $action): RedirectResponse
    {
        try {
            $action->execute($request->validated(), $request->user());
        } catch (UniqueConstraintViolationException) {
            return redirect()->back()->withErrors(['stream' => 'A class with this stream already exists in this year group.'])->withInput();
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['class' => $e->getMessage()])->withInput();
        }

        return to_route('classes.index')
            ->with('message', 'Class created.');
    }

    public function edit(SchoolClass $schoolClass): Response
    {
        $this->authorize('update', $schoolClass);

        return Inertia::render('core/classes/edit', [
            'schoolClass' => $schoolClass->load('yearGroup.section'),
        ]);
    }

    public function update(UpdateClassRequest $request, SchoolClass $schoolClass, UpdateClassAction $action): RedirectResponse
    {
        try {
            $action->execute($schoolClass, $request->validated(), $request->user());
        } catch (UniqueConstraintViolationException) {
            return redirect()->back()->withErrors(['stream' => 'A class with this stream already exists in this year group.']);
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['class' => $e->getMessage()])->withInput();
        }

        return to_route('classes.index')
            ->with('message', 'Class updated.');
    }

    public function destroy(SchoolClass $schoolClass, DeleteClassAction $action): RedirectResponse
    {
        try {
            $action->execute($schoolClass, request()->user());
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['class' => $e->getMessage()]);
        }

        return to_route('classes.index')
            ->with('message', 'Class deleted.');
    }
}
