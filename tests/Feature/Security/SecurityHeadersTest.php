<?php

namespace Tests\Feature\Security;

use Illuminate\Http\Request;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    public function test_security_headers_present_on_response(): void
    {
        $response = $this->get('/');

        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('X-XSS-Protection', '0');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $response->assertHeader('Cross-Origin-Opener-Policy', 'same-origin');
        $response->assertHeader('Content-Security-Policy', "frame-ancestors 'self'; base-uri 'self'; object-src 'none'; form-action 'self'");
    }

    public function test_hsts_not_sent_in_non_production(): void
    {
        // APP_ENV=testing in test suite — HSTS must not be present
        $response = $this->get('/');

        $response->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_hsts_not_sent_over_http_even_in_production(): void
    {
        config(['app.env' => 'production']);

        // Test request is plain HTTP, so secure() = false — no HSTS
        $response = $this->get('/');

        $response->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_forged_x_forwarded_for_does_not_change_ip_when_proxies_not_trusted(): void
    {
        config(['app.trusted_proxies' => null]);

        $this->app['router']->get('/__test/ip', fn (Request $r) => $r->ip());

        $response = $this->withServerVariables([
            'REMOTE_ADDR' => '127.0.0.1',
            'HTTP_X_FORWARDED_FOR' => '9.9.9.9',
        ])->get('/__test/ip');

        $response->assertSee('127.0.0.1');
        $response->assertDontSee('9.9.9.9');
    }
}
