<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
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

        Password::defaults(function () {
            $rule = Password::min(12)->mixedCase()->numbers();

            return $this->app->isProduction() ? $rule->uncompromised() : $rule;
        });

        RateLimiter::for('login', fn (Request $r) => Limit::perMinute(50)->by($r->ip()));

        RateLimiter::for('password-reset', fn (Request $r) => [
            Limit::perMinute(3)->by(Str::lower($r->input('email', '')).'|'.$r->ip()),
            Limit::perMinute(20)->by($r->ip()),
        ]);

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
