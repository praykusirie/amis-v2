<?php

namespace App\Http\Middleware;

use App\Modules\Core\Actions\ListCurrentTermLabelsAction;
use App\Modules\Identity\Services\EffectivePermissionService;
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
            ],
            // Read-only text for the top bar; the year and term are never chosen by the user.
            'schoolTerms' => fn () => $request->user() ? app(ListCurrentTermLabelsAction::class)->execute() : [],
            'flash' => [
                'message' => fn () => $request->session()->get('message'),
                'status' => fn () => $request->session()->get('status'),
                // Plain, user-safe text only: never pass exception messages through here.
                'error' => fn () => $request->session()->get('error'),
            ],
        ]);
    }
}
