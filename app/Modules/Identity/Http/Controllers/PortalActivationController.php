<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsurePortalOnlyUser;
use App\Modules\Identity\Actions\AcceptPortalInviteAction;
use App\Modules\Identity\Exceptions\PortalInviteException;
use App\Modules\Identity\Http\Requests\ActivatePortalRequest;
use App\Modules\Identity\Models\PortalInvite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/** The public page where a parent opens their account. Says nothing about who exists. */
class PortalActivationController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('portal/activate', ['token' => null, 'valid' => true]);
    }

    public function link(string $token): Response
    {
        $valid = PortalInvite::where('channel', 'email')->where('token_hash', PortalInvite::hashSecret($token))->open()->exists();

        return Inertia::render('portal/activate', ['token' => $valid ? $token : null, 'valid' => $valid]);
    }

    public function store(ActivatePortalRequest $request, AcceptPortalInviteAction $action): RedirectResponse
    {
        try {
            $user = $action->execute($request->safe()->only(['token', 'identifier', 'code', 'password']));
        } catch (PortalInviteException $e) {
            return back()->withErrors(['code' => $e->getMessage()]);
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route(EnsurePortalOnlyUser::LANDING)->with('message', 'Your account is ready.');
    }
}
