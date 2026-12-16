<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Actions\DeactivateSubjectAction;
use App\Modules\Core\Actions\StoreSubjectAction;
use App\Modules\Core\Actions\UpdateSubjectAction;
use App\Modules\Core\Http\Requests\StoreSubjectRequest;
use App\Modules\Core\Http\Requests\UpdateSubjectRequest;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Subject;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SubjectController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Subject::class);

        $user = $request->user();
        $query = Subject::with('section')->orderBy('section_id')->orderBy('name');

        if (! $user->hasRole(['super_admin', 'admin'])) {
            $sectionIds = $user->scopedSections()->pluck('sections.id');
            $query->whereIn('section_id', $sectionIds);
        }

        if ($request->filled('section_id')) {
            $query->where('section_id', (int) $request->get('section_id'));
        }

        $sections = Section::orderBy('sort_order')->get(['id', 'name', 'code']);

        return Inertia::render('teaching/subjects/index', [
            'subjects' => $query->get(),
            'sections' => $sections,
            'filters' => ['section_id' => $request->get('section_id')],
            'canManage' => $user->can('subjects.manage'),
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', Subject::class);

        $user = request()->user();
        $query = Section::orderBy('sort_order');

        if (! $user->hasRole(['super_admin', 'admin'])) {
            $sectionIds = $user->scopedSections()->pluck('sections.id');
            $query->whereIn('id', $sectionIds);
        }

        return Inertia::render('teaching/subjects/create', [
            'sections' => $query->get(['id', 'name', 'code']),
        ]);
    }

    public function store(StoreSubjectRequest $request, StoreSubjectAction $action): RedirectResponse
    {
        try {
            $action->execute($request->validated(), $request->user());
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['subject' => $e->getMessage()])->withInput();
        }

        return to_route('subjects.index')->with('message', 'Subject created.');
    }

    public function edit(Subject $subject): Response
    {
        $this->authorize('update', $subject);

        return Inertia::render('teaching/subjects/edit', [
            'subject' => $subject->load('section'),
        ]);
    }

    public function update(UpdateSubjectRequest $request, Subject $subject, UpdateSubjectAction $action): RedirectResponse
    {
        try {
            $action->execute($request->validated(), $subject, $request->user());
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['subject' => $e->getMessage()])->withInput();
        }

        return to_route('subjects.index')->with('message', 'Subject updated.');
    }

    public function deactivate(Subject $subject, DeactivateSubjectAction $action): RedirectResponse
    {
        try {
            $action->execute($subject, request()->user());
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['subject' => $e->getMessage()]);
        }

        return to_route('subjects.index')->with('message', 'Subject deactivated.');
    }
}
