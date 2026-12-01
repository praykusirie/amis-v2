<?php

namespace Tests\Feature\Console;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\TestCase;

class UnlockLoginCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_clears_the_per_email_account_lockout(): void
    {
        $email = 'locked@example.com';
        $emailKey = Str::transliterate(Str::lower($email));

        for ($i = 0; $i < 20; $i++) {
            RateLimiter::hit($emailKey, 3600);
        }

        $response = $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])
            ->postJson('/login', ['email' => $email, 'password' => 'wrong']);

        $response->assertStatus(422);
        $response->assertJsonPath('errors.email.0', fn (string $v): bool => str_contains($v, 'Please contact the school office'));

        $this->artisan('app:unlock-login', ['email' => $email])
            ->assertExitCode(0);

        $response = $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])
            ->postJson('/login', ['email' => $email, 'password' => 'wrong']);

        $response->assertStatus(422);
        $response->assertJsonPath('errors.email.0', fn (string $v): bool => ! str_contains($v, 'Please contact the school office'));
    }

    public function test_it_clears_the_per_email_ip_throttle_when_ip_given(): void
    {
        $email = 'user@example.com';
        $ip = '192.168.1.100';
        $throttleKey = Str::transliterate(Str::lower($email).'|'.$ip);

        for ($i = 0; $i < 5; $i++) {
            RateLimiter::hit($throttleKey);
        }

        $response = $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson('/login', ['email' => $email, 'password' => 'wrong']);

        $response->assertStatus(422);
        $response->assertJsonPath('errors.email.0', fn (string $v): bool => str_contains($v, 'Please try again in'));

        $this->artisan('app:unlock-login', ['email' => $email, '--ip' => $ip])
            ->assertExitCode(0);

        $response = $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson('/login', ['email' => $email, 'password' => 'wrong']);

        $response->assertStatus(422);
        $response->assertJsonPath('errors.email.0', fn (string $v): bool => ! str_contains($v, 'Please try again in'));
    }
}
