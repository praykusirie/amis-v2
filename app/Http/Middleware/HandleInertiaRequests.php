<?php

namespace App\Http\Middleware;

use App\Modules\Core\Actions\ListCurrentTermLabelsAction;
use App\Modules\Core\Support\AllowedNavigation;
use App\Modules\Identity\Models\Guardian;
use App\Modules\Identity\Services\EffectivePermissionService;
use App\Modules\Portal\Support\PortalShell;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return array_merge(parent::share($request), [
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user()?->only(['id', 'name', 'email', 'email_verified_at']),
                'abilities' => $request->user()
                    ? app(EffectivePermissionService::class)->effectiveAbilities($request->user())
                    : [],
                // Only for the "My children's report cards" menu entry; every route is still checked on the server.
                'portal_only' => $request->user()?->isPortalOnly() === true,
                'is_guardian' => fn () => $request->user() !== null && Guardian::where('user_id', $request->user()->id)->exists(),
            ],
            // Menu entries to leave out although the permission allows the page; see AllowedNavigation. Never a security check.
            'navigation' => fn () => ['denied' => $this->portalOnly($request) ? [] : $this->deniedNavigation($request)],
            // Read-only text for the top bar; the year and term are never chosen by the user.
            'schoolTerms' => fn () => $request->user() ? ($this->portalOnly($request) ? PortalShell::terms($request, $request->user()) : app(ListCurrentTermLabelsAction::class)->execute()) : [],
            // The portal header only: the school name, on portal pages.
            'portalSchool' => fn () => $request->user() !== null && $request->is('portal', 'portal/*') ? PortalShell::schoolName() : null,
            'flash' => [
                'message' => fn () => $request->session()->get('message'),
                'status' => fn () => $request->session()->get('status'),
                // Counts of the last approve, publish or reverse (ids and numbers only): the screen reads "N remaining" from it.
                'approval' => fn () => $request->session()->get('approval'),
                // A one-time activation code for staff to hand over: shown once, never stored.
                'portal_invite' => fn () => $request->session()->get('portal_invite'),
                // Plain, user-safe text only: never pass exception messages through here.
                'error' => fn () => $request->session()->get('error'),
            ],
        ]);
    }

    /** A parent-only account (same definition as EnsurePortalOnlyUser): it gets no staff menu data. */
    private function portalOnly(Request $request): bool
    {
        return $request->user()?->isPortalOnly() === true;
    }

    /**
     * The menu is a convenience, so a failure here shows the full menu instead of breaking the page; routes still enforce access.
     *
     * @return list<string>
     */
    private function deniedNavigation(Request $request): array
    {
        if ($request->user() === null) {
            return [];
        }

        try {
            return app(AllowedNavigation::class)->deniedFor($request->user());
        } catch (\Throwable $e) {
            report($e);

            return [];
        }
    }
}
