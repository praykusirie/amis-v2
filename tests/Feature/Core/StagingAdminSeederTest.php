<?php

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\StagingAdminSeeder;
use Illuminate\Support\Facades\Hash;

function seedStagingAdmin(string $environment = 'staging'): void
{
    app()['env'] = $environment;
    try {
        (new StagingAdminSeeder)->run();
    } finally {
        app()['env'] = 'testing';
    }
}

it('creates a verified super admin with a random password', function () {
    seedStagingAdmin();

    $user = User::where('email', StagingAdminSeeder::EMAIL)->firstOrFail();

    expect($user->hasRole('super_admin'))->toBeTrue()
        ->and($user->is_active)->toBeTrue()
        ->and($user->email_verified_at)->not->toBeNull()
        ->and(Hash::check('password', $user->password))->toBeFalse();
});

it('leaves an existing account and its password alone when run again', function () {
    seedStagingAdmin();
    $hash = User::where('email', StagingAdminSeeder::EMAIL)->value('password');

    seedStagingAdmin();

    expect(User::where('email', StagingAdminSeeder::EMAIL)->pluck('password')->all())->toBe([$hash]);
});

it('refuses outside staging', function (string $environment) {
    expect(fn () => seedStagingAdmin($environment))->toThrow(RuntimeException::class);
    expect(User::where('email', StagingAdminSeeder::EMAIL)->exists())->toBeFalse();
})->with(['production', 'local', 'testing']);

it('is not part of the normal seed', function () {
    expect(file_get_contents((new ReflectionClass(DatabaseSeeder::class))->getFileName()))
        ->not->toContain('StagingAdminSeeder');
});

it('lets the owner set a password from the reset link in the log file', function () {
    seedStagingAdmin();
    $log = storage_path('framework/testing/staging-mail.log');
    @unlink($log);
    config([
        'mail.default' => 'log',
        'logging.default' => 'single',
        'logging.channels.single.path' => $log,
        'logging.channels.single.level' => 'debug',
    ]);

    $this->post(route('password.email'), ['email' => StagingAdminSeeder::EMAIL])->assertSessionHasNoErrors();

    preg_match('#/reset-password/([A-Za-z0-9]+)\?email=#', (string) file_get_contents($log), $link);
    @unlink($log);
    expect($link)->not->toBeEmpty();

    $this->post(route('password.store'), [
        'token' => $link[1],
        'email' => StagingAdminSeeder::EMAIL,
        'password' => 'Chosen-By-Owner-1',
        'password_confirmation' => 'Chosen-By-Owner-1',
    ])->assertSessionHasNoErrors();

    $user = User::where('email', StagingAdminSeeder::EMAIL)->firstOrFail();
    expect(Hash::check('Chosen-By-Owner-1', $user->password))->toBeTrue();

    // 2FA is compulsory for this role: the first sign-in lands on the set-up page.
    $this->actingAs($user)->get(route('home'))->assertRedirect(route('two-factor.index'));
});
