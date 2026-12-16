<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Actions\DeleteYearGroupAction;
use App\Modules\Core\Actions\StoreYearGroupAction;
use App\Modules\Core\Actions\UpdateYearGroupAction;
use App\Modules\Core\Http\Requests\StoreYearGroupRequest;
use App\Modules\Core\Http\Requests\UpdateYearGroupRequest;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\YearGroup;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class YearGroupController extends Controller
{
    use AuthorizesRequests;

    public function index(): Response
    {
        $this->authorize('viewAny', YearGroup::class);

        $user = request()->user();
        $query = YearGroup::with('section')->orderBy('section_id')->orderBy('sort_order');

        if (! $user->hasRole(['super_admin', 'admin'])) {
            $sectionIds = $user->scopedSections()->pluck('sections.id');
            $query->whereIn('section_id', $sectionIds);
        }

        if ($sectionId = request()->integer('section_id')) {
            $query->where('section_id', $sectionId);
        }

        return Inertia::render('core/year-groups/index', [
            'sections' => Section::visibleTo($user)->orderBy('sort_order')->get(['id', 'name']),
            'filters' => ['section_id' => $sectionId ?: null],
            'yearGroups' => $query->get(),
            'canManage' => $user->can('year_groups.manage'),
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', YearGroup::class);

        $user = request()->user();
        $query = Section::orderBy('sort_order');

        if (! $user->hasRole(['super_admin', 'admin'])) {
            $sectionIds = $user->scopedSections()->pluck('sections.id');
            $query->whereIn('id', $sectionIds);
        }

        return Inertia::render('core/year-groups/create', [
            'sections' => $query->get(),
        ]);
    }

    public function store(StoreYearGroupRequest $request, StoreYearGroupAction $action): RedirectResponse
    {
        try {
            $yearGroup = $action->execute($request->validated(), $request->user());
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['year_group' => $e->getMessage()])->withInput();
        }

        return to_route('year-groups.index')
            ->with('message', "Year group '{$yearGroup->name}' created.");
    }

    public function edit(YearGroup $yearGroup): Response
    {
        $this->authorize('update', $yearGroup);

        return Inertia::render('core/year-groups/edit', [
            'yearGroup' => $yearGroup->load('section'),
        ]);
    }

    public function update(UpdateYearGroupRequest $request, YearGroup $yearGroup, UpdateYearGroupAction $action): RedirectResponse
    {
        try {
            $action->execute($yearGroup, $request->validated(), $request->user());
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['year_group' => $e->getMessage()])->withInput();
        }

        return to_route('year-groups.index')
            ->with('message', "Year group '{$yearGroup->name}' updated.");
    }

    public function destroy(YearGroup $yearGroup, DeleteYearGroupAction $action): RedirectResponse
    {
        try {
            $action->execute($yearGroup, request()->user());
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['year_group' => $e->getMessage()]);
        }

        return to_route('year-groups.index')
            ->with('message', 'Year group deleted.');
    }
}
