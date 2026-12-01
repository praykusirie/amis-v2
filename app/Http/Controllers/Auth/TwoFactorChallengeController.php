<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;

class TwoFactorChallengeController extends Controller
{
    public function create(Request $request): Response|RedirectResponse
    {
        if (! $this->hasPendingLogin($request)) {
            return redirect()->route('login');
        }

        if ($this->pendingLoginExpired($request)) {
            $this->clearPendingLogin($request);

            return redirect()->route('login');
        }

        return Inertia::render('auth/two-factor-challenge');
    }

    public function store(Request $request): RedirectResponse
    {
        if (! $this->hasPendingLogin($request)) {
            return redirect()->route('login');
        }

        if ($this->pendingLoginExpired($request)) {
            $this->clearPendingLogin($request);

            return redirect()->route('login');
        }

        $user = User::find($request->session()->get('login.id'));

        if (! $user || ! $user->hasEnabledTwoFactorAuthentication()) {
            $this->clearPendingLogin($request);

            return redirect()->route('login');
        }

        $code = (string) $request->input('code', '');

        if ($this->verifyCode($user, $code)) {
            $this->clearPendingLogin($request);
            Auth::login($user);
            $request->session()->regenerate();
            RateLimiter::clear($this->throttleKey($request));

            return redirect()->intended(route('dashboard', absolute: false));
        }

        $failures = $request->session()->increment('login.failures');

        if ($failures >= 10) {
            $this->clearPendingLogin($request);

            return redirect()->route('login');
        }

        throw ValidationException::withMessages(['code' => __('auth.failed')]);
    }

    private function hasPendingLogin(Request $request): bool
    {
        return $request->session()->has('login.id');
    }

    private function pendingLoginExpired(Request $request): bool
    {
        return now()->isAfter($request->session()->get('login.expires_at'));
    }

    private function clearPendingLogin(Request $request): void
    {
        $request->session()->forget(['login.id', 'login.expires_at', 'login.failures']);
    }

    private function throttleKey(Request $request): string
    {
        return $request->session()->get('login.id', '').'|'.$request->ip();
    }

    private function verifyCode(User $user, string $code): bool
    {
        // Verify TOTP — Fortify's provider records used codes in the cache,
        // so the same code is rejected on subsequent attempts (replay protection).
        if (app(TwoFactorAuthenticationProvider::class)->verify(
            Fortify::currentEncrypter()->decrypt($user->two_factor_secret),
            $code
        )) {
            return true;
        }

        // Verify recovery codes with hash_equals (constant-time comparison).
        foreach ($user->recoveryCodes() as $recoveryCode) {
            if (hash_equals($recoveryCode, $code)) {
                $user->replaceRecoveryCode($recoveryCode);

                return true;
            }
        }

        return false;
    }
}
