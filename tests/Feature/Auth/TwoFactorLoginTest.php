<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorLoginTest extends TestCase
{
    use RefreshDatabase;

    // ── Helpers ──────────────────────────────────────────────────────────────

    private function createConfirmed2FAUser(): User
    {
        $user = User::factory()->create();
        app(EnableTwoFactorAuthentication::class)($user);
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();

        return $user->fresh();
    }

    private function validTotpCode(User $user): string
    {
        $secret = Fortify::currentEncrypter()->decrypt($user->two_factor_secret);

        return (new Google2FA)->getCurrentOtp($secret);
    }

    private function startPendingLogin(User $user): void
    {
        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);
    }

    // ── Tests ─────────────────────────────────────────────────────────────────

    public function test_user_without_2fa_logs_in_directly(): void
    {
        $user = User::factory()->create();
        $response = $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_user_with_unconfirmed_2fa_logs_in_directly(): void
    {
        $user = User::factory()->create();
        app(EnableTwoFactorAuthentication::class)($user);
        // Secret is set but two_factor_confirmed_at is null — not "enabled"

        $response = $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_user_with_2fa_is_redirected_to_challenge_not_logged_in(): void
    {
        $user = $this->createConfirmed2FAUser();
        $response = $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        $this->assertGuest();
        $response->assertRedirect(route('two-factor.login'));
    }

    public function test_challenge_get_with_no_pending_login_redirects_to_login(): void
    {
        $response = $this->get('/two-factor-challenge');
        $response->assertRedirect(route('login'));
    }

    public function test_correct_totp_code_logs_in_and_regenerates_session(): void
    {
        $user = $this->createConfirmed2FAUser();
        $this->startPendingLogin($user);
        $beforeSessionId = session()->getId();

        $code = $this->validTotpCode($user);
        $response = $this->post('/two-factor-challenge', ['code' => $code]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
        $this->assertNotSame($beforeSessionId, session()->getId());
    }

    public function test_wrong_code_returns_validation_error_and_stays_guest(): void
    {
        $user = $this->createConfirmed2FAUser();
        $this->startPendingLogin($user);

        $response = $this->post('/two-factor-challenge', ['code' => '000000']);

        $this->assertGuest();
        $response->assertSessionHasErrors('code');
    }

    public function test_expired_pending_login_redirects_to_login(): void
    {
        $user = $this->createConfirmed2FAUser();
        $this->startPendingLogin($user);

        $this->travel(6)->minutes();

        $response = $this->post('/two-factor-challenge', ['code' => '000000']);

        $this->assertGuest();
        $response->assertRedirect(route('login'));
    }

    public function test_challenge_throttles_after_five_requests_in_one_minute(): void
    {
        $user = $this->createConfirmed2FAUser();
        $this->startPendingLogin($user);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/two-factor-challenge', ['code' => '000000']);
        }

        $response = $this->post('/two-factor-challenge', ['code' => '000000']);
        $response->assertStatus(429);
    }

    public function test_two_different_ips_share_the_per_user_limit(): void
    {
        $user = $this->createConfirmed2FAUser();
        $this->startPendingLogin($user);

        for ($i = 0; $i < 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '1.2.3.4'])
                ->post('/two-factor-challenge', ['code' => '000000']);
        }

        // 6th attempt from a different IP — the limiter is keyed by user, not IP
        $response = $this->withServerVariables(['REMOTE_ADDR' => '5.6.7.8'])
            ->post('/two-factor-challenge', ['code' => '000000']);

        $response->assertStatus(429);
    }

    public function test_ten_wrong_codes_clears_pending_login(): void
    {
        $user = $this->createConfirmed2FAUser();
        $this->startPendingLogin($user);

        // 5 failures in minute 1 (counter = 5)
        for ($i = 0; $i < 5; $i++) {
            $this->post('/two-factor-challenge', ['code' => '000000']);
        }

        // Travel past the throttle window; pending login expires_at is still 4+ min away
        $this->travel(61)->seconds();

        // 4 more failures in minute 2 (counter = 9)
        for ($i = 0; $i < 4; $i++) {
            $this->post('/two-factor-challenge', ['code' => '000000']);
        }

        // 10th failure clears pending login and redirects to login
        $response = $this->post('/two-factor-challenge', ['code' => '000000']);
        $response->assertRedirect(route('login'));
        $this->assertGuest();

        // Confirm pending login is gone
        $this->get('/two-factor-challenge')->assertRedirect(route('login'));
    }

    public function test_replay_of_code_across_a_second_pending_login_is_rejected(): void
    {
        $user = $this->createConfirmed2FAUser();

        // First login — use a valid code
        $this->startPendingLogin($user);
        $code = $this->validTotpCode($user);
        $this->post('/two-factor-challenge', ['code' => $code]);
        $this->assertAuthenticated();

        // Log out, start a fresh pending login
        $this->post('/logout');
        $this->assertGuest();
        $this->startPendingLogin($user);

        // Same code must be rejected (Fortify's cache-based replay protection)
        $response = $this->post('/two-factor-challenge', ['code' => $code]);
        $this->assertGuest();
        $response->assertSessionHasErrors('code');
    }

    public function test_recovery_code_logs_in(): void
    {
        $user = $this->createConfirmed2FAUser();
        $this->startPendingLogin($user);

        $recoveryCode = $user->recoveryCodes()[0];
        $this->post('/two-factor-challenge', ['code' => $recoveryCode]);

        $this->assertAuthenticated();
    }

    public function test_recovery_code_cannot_be_used_twice(): void
    {
        $user = $this->createConfirmed2FAUser();
        $recoveryCode = $user->recoveryCodes()[0];

        // First use: success
        $this->startPendingLogin($user);
        $this->post('/two-factor-challenge', ['code' => $recoveryCode]);
        $this->assertAuthenticated();

        $this->post('/logout');

        // Start second pending login; same (now replaced) code must fail
        $this->startPendingLogin($user);
        $response = $this->post('/two-factor-challenge', ['code' => $recoveryCode]);
        $this->assertGuest();
        $response->assertSessionHasErrors('code');
    }
}
