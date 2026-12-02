<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FortifyConfigTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_has_two_factor_authenticatable_trait(): void
    {
        $user = User::factory()->create();

        // hasEnabledTwoFactorAuthentication() comes from TwoFactorAuthenticatable
        $this->assertFalse($user->hasEnabledTwoFactorAuthentication());
    }

    public function test_two_factor_columns_are_hidden_from_serialization(): void
    {
        $user = User::factory()->create();
        $array = $user->toArray();

        $this->assertArrayNotHasKey('two_factor_secret', $array);
        $this->assertArrayNotHasKey('two_factor_recovery_codes', $array);
        $this->assertArrayNotHasKey('two_factor_confirmed_at', $array);
    }

    public function test_fortify_does_not_register_its_own_login_route(): void
    {
        // If Fortify::ignoreRoutes() is not called, Fortify registers POST /login
        // which shadows our own. Confirm our route is the only one registered.
        $routes = collect(app('router')->getRoutes()->getRoutesByMethod()['POST'] ?? []);
        $loginRoutes = $routes->filter(fn ($r) => $r->uri() === 'login');

        $this->assertCount(1, $loginRoutes, 'Fortify must not register duplicate login routes');
    }
}
