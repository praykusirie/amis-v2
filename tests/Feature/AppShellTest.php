<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AppShellTest extends TestCase
{
    use RefreshDatabase;

    // ── Task 1: Blade / font ─────────────────────────────────────────────────

    public function test_blade_has_no_bunny_or_google_font_links(): void
    {
        $blade = file_get_contents(resource_path('views/app.blade.php'));

        $this->assertStringNotContainsString('fonts.bunny.net', $blade);
        $this->assertStringNotContainsString('fonts.googleapis.com', $blade);
    }

    public function test_blade_has_no_flash_script_matching_appearance_key(): void
    {
        $blade = file_get_contents(resource_path('views/app.blade.php'));

        $this->assertStringContainsString("localStorage.getItem('appearance')", $blade);
        $this->assertStringContainsString("'dark'", $blade);
        $this->assertStringContainsString("'light'", $blade);
    }

    public function test_blade_references_favicon_png(): void
    {
        $blade = file_get_contents(resource_path('views/app.blade.php'));

        $this->assertStringContainsString('favicon.png', $blade);
        $this->assertStringNotContainsString('favicon.ico', $blade);
        $this->assertStringNotContainsString('favicon.svg', $blade);
    }

    public function test_dark_primary_foreground_token_is_dark(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));

        $darkBlock = substr($css, strpos($css, '.dark {'));
        $this->assertStringContainsString('--primary-foreground', $darkBlock);
        $this->assertStringNotContainsString('hsl(0, 0%, 98%)', $darkBlock);
    }

    // ── Task 4: Shared Inertia props ─────────────────────────────────────────

    public function test_shared_auth_user_contains_exactly_the_allowed_keys(): void
    {
        $user = User::factory()->create();
        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertInertia(
            fn ($page) => $page
                ->has('auth.user.id')
                ->has('auth.user.name')
                ->has('auth.user.email')
                ->has('auth.user.email_verified_at')
                ->missing('auth.user.two_factor_secret')
                ->missing('auth.user.two_factor_recovery_codes')
                ->missing('auth.user.two_factor_confirmed_at')
                ->missing('auth.user.created_at')
                ->missing('auth.user.updated_at')
                ->missing('auth.user.password')
        );
    }

    public function test_shared_auth_abilities_is_empty_array(): void
    {
        $user = User::factory()->create();
        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertInertia(
            fn ($page) => $page
                ->has('auth.abilities')
                ->where('auth.abilities', [])
        );
    }

    // ── Task 5: Navigation routes ─────────────────────────────────────────────

    public function test_all_navigation_route_names_exist(): void
    {
        $routeNames = [
            'dashboard',
        ];

        foreach ($routeNames as $name) {
            $this->assertTrue(Route::has($name), "Route '$name' is missing from Laravel's route list.");
        }
    }

    // ── Task 6: Home redirects + registration disabled ───────────────────────

    public function test_root_redirects_guest_to_login(): void
    {
        $this->get('/')->assertRedirect(route('login'));
    }

    public function test_root_redirects_authenticated_user_to_dashboard(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get('/')->assertRedirect(route('dashboard'));
    }

    public function test_registration_is_not_accessible(): void
    {
        $this->get('/register')->assertStatus(404);
    }

    // ── Task 7: Inertia error pages ───────────────────────────────────────────

    public function test_404_renders_inertia_error_page(): void
    {
        // assertInertia() reads viewData('page'), so no X-Inertia header — view response required.
        $response = $this->get('/this-route-does-not-exist-xyzzy');

        $response->assertStatus(404)
            ->assertInertia(fn ($page) => $page
                ->component('error')
                ->where('status', 404));
    }

    public function test_403_renders_inertia_error_page(): void
    {
        Route::get('/__test/forbidden', fn () => abort(403));

        $response = $this->get('/__test/forbidden');

        $response->assertStatus(403)
            ->assertInertia(fn ($page) => $page
                ->component('error')
                ->where('status', 403));
    }

    public function test_500_renders_inertia_error_page(): void
    {
        config(['app.debug' => false]);
        Route::get('/__test/broken', fn () => abort(500));

        $response = $this->get('/__test/broken');

        $response->assertStatus(500)
            ->assertInertia(fn ($page) => $page
                ->component('error')
                ->where('status', 500));
    }

    public function test_419_csrf_expiry_redirects_back_with_message(): void
    {
        // VerifyCsrfToken always skips in unit tests (runningUnitTests() == true),
        // so we throw TokenMismatchException directly through a test route instead.
        Route::get('/__test/token-mismatch', function () {
            throw new TokenMismatchException;
        });

        $response = $this->from(route('login'))->get('/__test/token-mismatch');

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('message', 'Your session has expired. Please try again.');
    }
}
