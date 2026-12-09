<?php

// Lessons: route-name allow lists must be tested with the full flow, not with users who already pass the rule.

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// ── Helpers ───────────────────────────────────────────────────────────────────

function makeAdmin(string $role = 'admin'): User
{
    (new RolesAndPermissionsSeeder)->run();
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

// ── Dashboard redirects to 2FA setup ─────────────────────────────────────────

test('admin without 2fa is redirected from dashboard to two-factor.index', function () {
    $admin = makeAdmin('admin');

    $this->actingAs($admin)
        ->get('/dashboard')
        ->assertRedirect(route('two-factor.index'));
});

test('super_admin without 2fa is redirected from dashboard to two-factor.index', function () {
    $admin = makeAdmin('super_admin');

    $this->actingAs($admin)
        ->get('/dashboard')
        ->assertRedirect(route('two-factor.index'));
});

// ── two-factor.index redirects to confirm-password ───────────────────────────

test('admin reaches confirm-password from two-factor setup page without password confirmed', function () {
    $admin = makeAdmin('admin');

    $this->actingAs($admin)
        ->get(route('two-factor.index'))
        ->assertRedirect(route('password.confirm'));
});

test('super_admin reaches confirm-password from two-factor setup page without password confirmed', function () {
    $admin = makeAdmin('super_admin');

    $this->actingAs($admin)
        ->get(route('two-factor.index'))
        ->assertRedirect(route('password.confirm'));
});

// ── POST confirm-password with correct password succeeds (no loop) ────────────

test('admin can confirm password via POST without redirect loop', function () {
    $admin = makeAdmin('admin');

    $response = $this->actingAs($admin)
        ->post(route('password.confirm.store'), ['password' => 'password']);

    $response->assertRedirect();
    $response->assertSessionMissing('errors');

    expect(session('auth.password_confirmed_at'))->not->toBeNull();
});

test('super_admin can confirm password via POST without redirect loop', function () {
    $admin = makeAdmin('super_admin');

    $response = $this->actingAs($admin)
        ->post(route('password.confirm.store'), ['password' => 'password']);

    $response->assertRedirect();
    $response->assertSessionMissing('errors');

    expect(session('auth.password_confirmed_at'))->not->toBeNull();
});

// ── Wrong password shows validation error, does not loop ─────────────────────

test('wrong password returns validation error and does not loop for admin', function () {
    $admin = makeAdmin('admin');

    $response = $this->actingAs($admin)
        ->post(route('password.confirm.store'), ['password' => 'wrongpassword']);

    $response->assertSessionHasErrors('password');
    expect(session('auth.password_confirmed_at'))->toBeNull();
});

// ── Setup page loads after password confirmed ─────────────────────────────────

test('two-factor setup page loads after password is confirmed for admin', function () {
    $admin = makeAdmin('admin');

    $this->actingAs($admin)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('two-factor.index'))
        ->assertOk();
});

// ── Allow-listed routes pass through without redirect ─────────────────────────

test('admin can reach logout route without 2fa', function () {
    $admin = makeAdmin('admin');

    // POST logout should not be caught by the middleware and loop
    $this->actingAs($admin)
        ->post(route('logout'))
        ->assertRedirect();
});

test('admin can reach GET confirm-password without 2fa (no loop)', function () {
    $admin = makeAdmin('admin');

    $this->actingAs($admin)
        ->get(route('password.confirm'))
        ->assertOk();
});

test('admin can reach two-factor enable POST without 2fa middleware loop', function () {
    $admin = makeAdmin('admin');

    // No password confirmed → Fortify redirects to confirm-password, not into 2FA middleware loop
    $this->actingAs($admin)
        ->post(route('two-factor.enable'))
        ->assertRedirect(route('password.confirm'));
});
