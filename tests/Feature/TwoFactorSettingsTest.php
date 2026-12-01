<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorSettingsTest extends TestCase
{
    use RefreshDatabase;

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function actingAsWithConfirmedPassword(User $user): static
    {
        return $this->actingAs($user)->withSession([
            'auth.password_confirmed_at' => time(),
        ]);
    }

    private function enable2FA(User $user): void
    {
        app(EnableTwoFactorAuthentication::class)($user);
    }

    private function validTotpCode(User $user): string
    {
        $secret = Fortify::currentEncrypter()->decrypt($user->two_factor_secret);

        return (new Google2FA)->getCurrentOtp($secret);
    }

    // ── Unauthenticated ───────────────────────────────────────────────────────

    public function test_settings_page_requires_authentication(): void
    {
        $response = $this->get('/settings/two-factor');
        $response->assertRedirect('/login');
    }

    // ── password.confirm required ─────────────────────────────────────────────

    public function test_enable_requires_password_confirmation(): void
    {
        $user = User::factory()->create();
        $response = $this->actingAs($user)->post('/settings/two-factor');

        $response->assertRedirect('/confirm-password');
    }

    public function test_qr_code_requires_password_confirmation(): void
    {
        $user = User::factory()->create();
        $this->enable2FA($user);

        $response = $this->actingAs($user)->get('/settings/two-factor/qr-code');
        $response->assertRedirect('/confirm-password');
    }

    public function test_recovery_codes_require_password_confirmation(): void
    {
        $user = User::factory()->create();
        $this->enable2FA($user);
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();

        $response = $this->actingAs($user)->get('/settings/two-factor/recovery-codes');
        $response->assertRedirect('/confirm-password');
    }

    // ── Enable and confirm ────────────────────────────────────────────────────

    public function test_enable_generates_secret_and_recovery_codes(): void
    {
        $user = User::factory()->create();
        $this->actingAsWithConfirmedPassword($user)->post('/settings/two-factor');

        $user->refresh();
        $this->assertNotNull($user->two_factor_secret);
        $this->assertNotNull($user->two_factor_recovery_codes);
        $this->assertNull($user->two_factor_confirmed_at);
        $this->assertFalse($user->hasEnabledTwoFactorAuthentication());
    }

    public function test_enable_does_nothing_when_already_confirmed(): void
    {
        $user = User::factory()->create();
        $this->enable2FA($user);
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();
        $user->refresh();
        $originalSecret = $user->two_factor_secret;

        $this->actingAsWithConfirmedPassword($user)->post('/settings/two-factor');

        $user->refresh();
        $this->assertSame($originalSecret, $user->two_factor_secret);
        $this->assertNotNull($user->two_factor_confirmed_at);
    }

    public function test_confirm_with_valid_code_sets_confirmed_at(): void
    {
        $user = User::factory()->create();
        $this->actingAsWithConfirmedPassword($user)->post('/settings/two-factor');
        $user->refresh();

        $code = $this->validTotpCode($user);
        $this->actingAsWithConfirmedPassword($user)->post('/settings/two-factor/confirm', ['code' => $code]);

        $user->refresh();
        $this->assertNotNull($user->two_factor_confirmed_at);
        $this->assertTrue($user->hasEnabledTwoFactorAuthentication());
    }

    public function test_confirm_with_invalid_code_fails(): void
    {
        $user = User::factory()->create();
        $this->actingAsWithConfirmedPassword($user)->post('/settings/two-factor');
        $user->refresh();

        $response = $this->actingAsWithConfirmedPassword($user)
            ->post('/settings/two-factor/confirm', ['code' => '000000']);

        $response->assertSessionHasErrors('code');
        $user->refresh();
        $this->assertNull($user->two_factor_confirmed_at);
    }

    // ── QR code (no-store) ────────────────────────────────────────────────────

    public function test_qr_code_endpoint_returns_svg_with_no_store_header(): void
    {
        $user = User::factory()->create();
        $this->enable2FA($user);
        // Not confirmed — QR should be accessible during setup

        $response = $this->actingAsWithConfirmedPassword($user)->get('/settings/two-factor/qr-code');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'image/svg+xml');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_qr_code_returns_404_when_already_confirmed(): void
    {
        $user = User::factory()->create();
        $this->enable2FA($user);
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();

        $response = $this->actingAsWithConfirmedPassword($user)->get('/settings/two-factor/qr-code');

        $response->assertStatus(404);
    }

    // ── Recovery codes (no-store) ─────────────────────────────────────────────

    public function test_recovery_codes_endpoint_returns_json_with_no_store_header(): void
    {
        $user = User::factory()->create();
        $this->enable2FA($user);
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();

        $response = $this->actingAsWithConfirmedPassword($user)->get('/settings/two-factor/recovery-codes');

        $response->assertStatus(200);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $response->assertJsonCount(8);
    }

    // ── Regenerate recovery codes ─────────────────────────────────────────────

    public function test_regenerate_recovery_codes_replaces_all_codes(): void
    {
        $user = User::factory()->create();
        $this->enable2FA($user);
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();
        $user->refresh();

        $originalCodes = $user->recoveryCodes();

        $this->actingAsWithConfirmedPassword($user)
            ->post('/settings/two-factor/recovery-codes');

        $user->refresh();
        $this->assertNotSame($originalCodes, $user->recoveryCodes());
    }

    // ── Disable ───────────────────────────────────────────────────────────────

    public function test_disable_clears_2fa(): void
    {
        $user = User::factory()->create();
        $this->enable2FA($user);
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();

        $this->actingAsWithConfirmedPassword($user)->delete('/settings/two-factor');

        $user->refresh();
        $this->assertNull($user->two_factor_secret);
        $this->assertNull($user->two_factor_confirmed_at);
        $this->assertFalse($user->hasEnabledTwoFactorAuthentication());
    }
}
