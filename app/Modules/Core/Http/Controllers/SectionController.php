<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Actions\DeleteSectionAction;
use App\Modules\Core\Actions\StoreSectionAction;
use App\Modules\Core\Actions\UpdateSectionAction;
use App\Modules\Core\Http\Requests\StoreSectionRequest;
use App\Modules\Core\Http\Requests\UpdateSectionRequest;
use App\Modules\Core\Models\Section;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class SectionController extends Controller
{
    use AuthorizesRequests;

    public function index(): Response
    {
        $this->authorize('viewAny', Section::class);

        return Inertia::render('core/sections/index', [
            'sections' => Section::orderBy('sort_order')->orderBy('name')->get(),
            'canManage' => request()->user()->can('sections.manage'),
        ]);
    }

    public function store(StoreSectionRequest $request, StoreSectionAction $action): RedirectResponse
    {
        $this->authorize('create', Section::class);

        $section = $action->execute($request->validated(), $request->user());

        return to_route('sections.index')->with('message', "Section '{$section->name}' created.");
    }

    public function edit(Section $section): Response
    {
        $this->authorize('update', $section);

        return Inertia::render('core/sections/edit', [
            'section' => $section,
        ]);
    }

    public function update(UpdateSectionRequest $request, Section $section, UpdateSectionAction $action): RedirectResponse
    {
        try {
            $action->execute($section, $request->validated(), $request->user());
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['section' => $e->getMessage()])->withInput();
        }

        return to_route('sections.index')->with('message', "Section '{$section->name}' updated.");
    }

    public function destroy(Section $section, DeleteSectionAction $action): RedirectResponse
    {
        try {
            $action->execute($section, request()->user());
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['section' => $e->getMessage()]);
        }

        return to_route('sections.index')->with('message', "Section '{$section->name}' deleted.");
    }
}
