<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RateLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_six_failed_logins_from_same_ip_different_emails_do_not_trigger_ip_ceiling(): void
    {
        for ($i = 1; $i <= 6; $i++) {
            $response = $this->postJson('/login', [
                'email' => "user{$i}@example.com",
                'password' => 'wrong-password',
            ]);

            $response->assertStatus(422);
        }
    }

    public function test_fifty_first_login_from_same_ip_hits_ip_ceiling(): void
    {
        for ($i = 1; $i <= 50; $i++) {
            $this->postJson('/login', [
                'email' => "ceiling{$i}@example.com",
                'password' => 'wrong-password',
            ]);
        }

        $response = $this->postJson('/login', [
            'email' => 'ceiling51@example.com',
            'password' => 'wrong-password',
        ]);

        $response->assertStatus(429);
    }

    public function test_six_failed_logins_same_email_hit_per_email_ip_limiter(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->postJson('/login', [
                'email' => 'target@example.com',
                'password' => 'wrong-password',
            ])->assertStatus(422);
        }

        $response = $this->postJson('/login', [
            'email' => 'target@example.com',
            'password' => 'wrong-password',
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('errors.email.0', fn (string $v): bool => str_contains($v, 'Please try again in'));
    }

    public function test_fourth_forgot_password_from_same_email_ip_returns_429(): void
    {
        for ($i = 1; $i <= 3; $i++) {
            $this->postJson('/forgot-password', [
                'email' => 'user@example.com',
            ]);
        }

        $response = $this->postJson('/forgot-password', [
            'email' => 'user@example.com',
        ]);

        $response->assertStatus(429);
    }

    public function test_twenty_one_failed_logins_same_email_different_ips_trigger_school_office_lockout(): void
    {
        for ($i = 1; $i <= 20; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.{$i}.1"])
                ->postJson('/login', [
                    'email' => 'victim@example.com',
                    'password' => 'wrong-password',
                ]);
        }

        $response = $this->withServerVariables(['REMOTE_ADDR' => '10.1.0.1'])
            ->postJson('/login', [
                'email' => 'victim@example.com',
                'password' => 'wrong-password',
            ]);

        $response->assertStatus(422);
        $response->assertJson([
            'errors' => ['email' => ['Too many login attempts. Please contact the school office.']],
        ]);
    }
}
