<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Actions\StoreGuardianAction;
use App\Modules\Identity\Actions\UpdateGuardianAction;
use App\Modules\Identity\Exceptions\GuardianMatchException;
use App\Modules\Identity\Http\Requests\StoreGuardianRequest;
use App\Modules\Identity\Http\Requests\UpdateGuardianRequest;
use App\Modules\Identity\Models\Guardian;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class GuardianController extends Controller
{
    use AuthorizesRequests;

    public function edit(Guardian $guardian): Response
    {
        $this->authorize('update', $guardian);

        return Inertia::render('guardians/edit', [
            'guardian' => $guardian,
        ]);
    }

    public function store(StoreGuardianRequest $request, StoreGuardianAction $action): RedirectResponse
    {
        try {
            $action->execute($request->validated(), $request->user());
        } catch (GuardianMatchException $e) {
            return redirect()->back()
                ->withErrors(['match' => $e->getMessage()])
                ->with('guardian_match', [
                    'id' => $e->getMatchId(),
                    'name' => $e->getMatchName(),
                    'masked_phone' => $e->getMaskedPhone(),
                    'masked_email' => $e->getMaskedEmail(),
                ]);
        }

        return redirect()->back()->with('message', 'Guardian added.');
    }

    public function update(UpdateGuardianRequest $request, Guardian $guardian, UpdateGuardianAction $action): RedirectResponse
    {
        $action->execute($guardian, $request->validated(), $request->user());

        return redirect()->back()->with('message', 'Guardian updated.');
    }
}
