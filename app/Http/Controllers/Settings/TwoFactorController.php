<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;

class TwoFactorController extends Controller
{
    public function show(Request $request): InertiaResponse
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('settings/two-factor', [
            'enabled' => $user->hasEnabledTwoFactorAuthentication(),
            'confirmed' => ! is_null($user->two_factor_confirmed_at),
            'hasSecret' => ! is_null($user->two_factor_secret),
            'canDisable' => ! $user->hasAnyRole(['admin', 'super_admin']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user()->fresh();

        if (! is_null($user->two_factor_confirmed_at)) {
            return back();
        }

        app(EnableTwoFactorAuthentication::class)($user);

        return back();
    }

    public function confirm(Request $request): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string']]);

        try {
            app(ConfirmTwoFactorAuthentication::class)($request->user(), $request->string('code'));
        } catch (ValidationException $e) {
            throw ValidationException::withMessages([
                'code' => $e->errors()['code'] ?? [__('The provided two factor authentication code was invalid.')],
            ]);
        }

        return back();
    }

    public function qrCode(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user()->fresh();

        if (! is_null($user->two_factor_confirmed_at)) {
            abort(404);
        }

        return response($user->twoFactorQrCodeSvg(), 200, [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function recoveryCodes(Request $request): JsonResponse
    {
        return response()->json($request->user()->recoveryCodes())
            ->header('Cache-Control', 'no-store');
    }

    public function regenerateRecoveryCodes(Request $request): RedirectResponse
    {
        app(GenerateNewRecoveryCodes::class)($request->user());

        return back();
    }

    public function destroy(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        // admin and super_admin must keep 2FA enabled (R8).
        if ($user->hasAnyRole(['admin', 'super_admin'])) {
            abort(403, 'Two-factor authentication cannot be disabled for admin accounts.');
        }

        app(DisableTwoFactorAuthentication::class)($user);

        return back();
    }
}
