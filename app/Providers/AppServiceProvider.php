<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Model::shouldBeStrict($this->app->environment(['local', 'testing']));

        if ($proxies = config('app.trusted_proxies')) {
            TrustProxies::at($proxies);
        }

        RateLimiter::for('login', fn (Request $r) => Limit::perMinute(50)->by($r->ip())
        );

        RateLimiter::for('password-reset', fn (Request $r) => [
            Limit::perMinute(3)->by(Str::lower($r->input('email', '')).'|'.$r->ip()),
            Limit::perMinute(20)->by($r->ip()),
        ]);
    }
}
