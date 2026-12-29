<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Http\Requests\StoreSavedViewRequest;
use App\Modules\Core\Models\SavedView;
use App\Modules\Core\Support\SavedViewPages;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;

class SavedViewController extends Controller
{
    use AuthorizesRequests;

    public function store(StoreSavedViewRequest $request): RedirectResponse
    {
        $page = (string) $request->input('page');

        SavedView::create([
            'user_id' => $request->user()->id,
            'page' => $page,
            'name' => trim((string) $request->input('name')),
            'filters' => SavedViewPages::clean($page, (array) $request->input('filters')),
        ]);

        return back()->with('message', 'View saved.');
    }

    public function destroy(SavedView $savedView): RedirectResponse
    {
        $this->authorize('delete', $savedView);

        $savedView->delete();

        return back()->with('message', 'View deleted.');
    }
}
