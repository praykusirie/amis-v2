<?php

namespace Tests\Feature\Console;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_a_user_with_verified_email_and_hashed_password(): void
    {
        $this->artisan('app:create-admin', ['--name' => 'Jane Admin', '--email' => 'jane@example.com'])
            ->expectsQuestion('Password', 'SecurePass123')
            ->expectsQuestion('Confirm password', 'SecurePass123')
            ->assertExitCode(0);

        $user = User::where('email', 'jane@example.com')->firstOrFail();

        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue(Hash::check('SecurePass123', $user->password));
    }

    public function test_it_rejects_duplicate_email(): void
    {
        User::factory()->create(['email' => 'existing@example.com']);

        $this->artisan('app:create-admin', ['--name' => 'Test User', '--email' => 'existing@example.com'])
            ->assertExitCode(1);

        $this->assertEquals(1, User::count());
    }

    public function test_it_rejects_weak_password(): void
    {
        $this->artisan('app:create-admin', ['--name' => 'Test User', '--email' => 'newuser@example.com'])
            ->expectsQuestion('Password', 'weak')
            ->expectsQuestion('Confirm password', 'weak')
            ->assertExitCode(1);

        $this->assertDatabaseMissing('users', ['email' => 'newuser@example.com']);
    }

    public function test_it_rejects_mismatched_password_confirmation(): void
    {
        $this->artisan('app:create-admin', ['--name' => 'Test User', '--email' => 'newuser@example.com'])
            ->expectsQuestion('Password', 'SecurePass123')
            ->expectsQuestion('Confirm password', 'DifferentPass456')
            ->assertExitCode(1);

        $this->assertDatabaseMissing('users', ['email' => 'newuser@example.com']);
    }

    public function test_it_lowercases_and_trims_the_email(): void
    {
        $this->artisan('app:create-admin', ['--name' => 'Jane Admin', '--email' => '  JANE@EXAMPLE.COM  '])
            ->expectsQuestion('Password', 'SecurePass123')
            ->expectsQuestion('Confirm password', 'SecurePass123')
            ->assertExitCode(0);

        $this->assertDatabaseHas('users', ['email' => 'jane@example.com']);
    }

    public function test_it_rejects_empty_name(): void
    {
        $this->artisan('app:create-admin', ['--name' => '   ', '--email' => 'newuser@example.com'])
            ->assertExitCode(1);

        $this->assertDatabaseMissing('users', ['email' => 'newuser@example.com']);
    }
}
