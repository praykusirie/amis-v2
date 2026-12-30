<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Default-deny for parent-only accounts: they reach only the routes named here, so a staff page added in the future is
 * closed to them without anyone remembering. Applied to the whole web group; staff and guests pass untouched.
 */
class EnsurePortalOnlyUser
{
    /** Route names a parent-only account may use. Add a portal page here, never a staff page. */
    public const ALLOWED = [
        'home', 'dashboard', 'logout',
        'portal.*', 'parent.report-cards.*', 'settings.sessions.*',
        'profile.edit', 'profile.update', 'password.edit', 'password.update', 'appearance',
        'password.confirm', 'password.confirm.store', 'two-factor.*',
    ];

    /** Where a parent lands after sign-in, and on / and /dashboard. */
    public const LANDING = 'portal.home';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $route = $request->route();

        if ($user === null || $route === null || ! $user->is_active || ! $user->isPortalOnly()) {
            return $next($request);
        }

        $name = (string) $route->getName();
        if (in_array($name, ['home', 'dashboard'], true)) {
            return redirect()->route(self::LANDING);
        }
        // `settings` is an unnamed redirect to the profile page.
        if (Str::is(self::ALLOWED, $name) || ($name === '' && $route->uri() === 'settings')) {
            return $next($request);
        }

        abort(403);
    }
}
