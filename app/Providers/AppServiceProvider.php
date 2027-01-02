<?php

namespace App\Providers;

use App\Models\User;
use App\Modules\Identity\Support\PortalIdentifier;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Fortify;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        Fortify::ignoreRoutes();
    }

    public function boot(): void
    {
        Model::shouldBeStrict($this->app->environment(['local', 'testing']));

        if ($proxies = config('app.trusted_proxies')) {
            TrustProxies::at($proxies);
        }

        // R5: min 8, max 64, mixedCase and numbers required, no uncompromised check.
        Password::defaults(fn () => Password::min(8)->max(64)->mixedCase()->numbers());

        RateLimiter::for('login', fn (Request $r) => Limit::perMinute(50)->by($r->ip()));

        RateLimiter::for('password-reset', fn (Request $r) => [
            Limit::perMinute(3)->by(Str::lower($r->input('email', '')).'|'.$r->ip()),
            Limit::perMinute(20)->by($r->ip()),
        ]);

        // Role administration: 30 writes a minute per person, so a stuck script or a stolen session cannot churn roles.
        RateLimiter::for('role-admin', fn (Request $r) => Limit::perMinute(30)->by('role-admin:'.($r->user()->id ?? $r->ip()))
            ->response(fn (Request $r, array $headers) => response('You are changing things very fast. Wait a minute and try again.', 429, $headers)));

        // Managers (heads and deputies) changing a person's extra permissions: 20 a minute per person.
        RateLimiter::for('role-delegate', fn (Request $r) => Limit::perMinute(20)->by('role-delegate:'.($r->user()->id ?? $r->ip()))
            ->response(fn (Request $r, array $headers) => response('You are changing things very fast. Wait a minute and try again.', 429, $headers)));

        RateLimiter::for('portal-activation', fn (Request $r) => [
            Limit::perMinute(10)->by($r->ip()),
            Limit::perHour(30)->by(Str::lower(PortalIdentifier::parse((string) $r->input('identifier', ''))['value'] ?? (string) $r->input('identifier', '')).'|'.$r->ip()),
        ]);

        // When a person last signed in (password or 2FA path), for the activation list.
        Event::listen(Login::class, fn (Login $e) => $e->user instanceof User ? $e->user->forceFill(['last_login_at' => now()])->saveQuietly() : null);

        RateLimiter::for('two-factor', function (Request $r) {
            $id = $r->session()->get('login.id');

            if ($id) {
                return [
                    Limit::perMinute(5)->by('2fa:'.$id),
                    Limit::perHour(20)->by('2fa-hour:'.$id),
                ];
            }

            return Limit::perMinute(5)->by('2fa-ip:'.$r->ip());
        });
    }
}
