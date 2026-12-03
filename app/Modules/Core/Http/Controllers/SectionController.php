<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Actions\StoreSectionAction;
use App\Modules\Core\Http\Requests\StoreSectionRequest;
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
        ]);
    }

    public function store(StoreSectionRequest $request, StoreSectionAction $action): RedirectResponse
    {
        $this->authorize('create', Section::class);

        $action->execute($request->validated());

        return to_route('sections.index');
    }
}
