<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireTwoFactorForAdmins
{
    /**
     * Routes that admin/super_admin may access even without confirmed 2FA.
     * Prevents redirect loops and allows the user to set up and log out.
     */
    private const ALLOW_LIST = [
        'two-factor.index',
        'two-factor.enable',
        'two-factor.confirm',
        'two-factor.qr-code',
        'two-factor.recovery-codes',
        'two-factor.recovery-codes.regenerate',
        'two-factor.disable',
        'password.confirm',
        'password.confirm.store',
        'logout',
        'password.reset',
        'password.store',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return $next($request);
        }

        if (! $user->hasAnyRole(['admin', 'super_admin'])) {
            return $next($request);
        }

        if ($user->hasEnabledTwoFactorAuthentication()) {
            return $next($request);
        }

        $routeName = $request->route()?->getName();

        if ($routeName && in_array($routeName, self::ALLOW_LIST, true)) {
            return $next($request);
        }

        return redirect()->route('two-factor.index')
            ->with('status', 'Two-factor authentication is required for your account. Please set it up to continue.');
    }
}
