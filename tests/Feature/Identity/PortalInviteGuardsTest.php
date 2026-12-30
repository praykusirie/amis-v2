<?php

use App\Models\User;
use App\Modules\Identity\Actions\IssuePortalInviteAction;
use App\Modules\Identity\Exceptions\PortalInviteException;
use App\Modules\Identity\Models\Guardian;
use App\Modules\Identity\Models\PortalInvite;
use Illuminate\Support\Facades\DB;
use Tests\Support\RouteSweep as Sweep;
use Tests\Support\World;

function guardWorld(): array
{
    $world = new World('primary');
    $world->guardian->update(['email' => 'mama@example.test', 'phone_e164' => '+255712000111', 'phone' => '0712000111']);

    return [$world, Sweep::userFor('admin')];
}

function guardCode(Guardian $guardian, User $actor): string
{
    return app(IssuePortalInviteAction::class)->execute($guardian, 'code', $actor)['secret'];
}

function guardBody(string $code, string $identifier = '+255712000111'): array
{
    return ['identifier' => $identifier, 'code' => $code, 'password' => 'Secret123x', 'password_confirmation' => 'Secret123x'];
}

it('refuses an open invitation when the contact was changed by any path other than the edit screen', function () {
    [$world, $admin] = guardWorld();
    $code = guardCode($world->guardian, $admin);
    $world->guardian->update(['email' => 'someone.else@example.test']);

    $this->post(route('portal.activate.store'), guardBody($code))->assertSessionHasErrors('code');
    expect(User::where('login_phone', '+255712000111')->exists())->toBeFalse()
        ->and(User::where('email', 'someone.else@example.test')->exists())->toBeFalse()
        ->and(PortalInvite::first()->revoked_reason)->toBe('contact_changed');
});

it('never lets an invitation take over a guardian who is already linked to an account', function () {
    [$world, $admin] = guardWorld();
    $code = guardCode($world->guardian, $admin);
    $staff = User::factory()->create(['email' => 'staff.member@example.test']);
    $staff->assignRole('subject_teacher');
    $world->guardian->update(['user_id' => $staff->id]);

    $this->post(route('portal.activate.store'), guardBody($code))->assertSessionHasErrors('code');
    expect($world->guardian->fresh()->user_id)->toBe($staff->id)
        ->and(User::where('login_phone', '+255712000111')->exists())->toBeFalse();
});

it('does not open a used invitation again, even if the account it made is gone', function () {
    [$world, $admin] = guardWorld();
    $code = guardCode($world->guardian, $admin);
    $this->post(route('portal.activate.store'), guardBody($code))->assertRedirect();
    auth()->logout();
    expect(PortalInvite::open()->count())->toBe(0);
    $world->guardian->update(['user_id' => null]);
    DB::table('users')->where('login_phone', '+255712000111')->delete();

    $this->post(route('portal.activate.store'), guardBody($code))->assertSessionHasErrors('code');
    expect(User::where('login_phone', '+255712000111')->exists())->toBeFalse();
});

it('pins that an account which appeared after the invitation blocks it (the unique indexes back this up)', function () {
    [$world, $admin] = guardWorld();
    $code = guardCode($world->guardian, $admin);
    $other = User::factory()->create(['email' => null]);
    $other->forceFill(['login_phone' => '+255712000111'])->save();

    $this->post(route('portal.activate.store'), guardBody($code))->assertSessionHasErrors('code');
    expect(User::where('login_phone', '+255712000111')->count())->toBe(1)->and($world->guardian->fresh()->user_id)->toBeNull();
});

it('refuses to invite a guardian with no current pupil', function () {
    [$world, $admin] = guardWorld();
    $world->student->update(['status' => 'left']);

    expect(fn () => app(IssuePortalInviteAction::class)->execute($world->guardian, 'code', $admin))
        ->toThrow(PortalInviteException::class, 'Link at least one current pupil');
    expect(PortalInvite::count())->toBe(0);
});

it('does not confine a user who holds the parent role next to another role', function () {
    $user = User::factory()->create();
    $user->assignRole(['parent', 'subject_teacher']);

    expect($user->isPortalOnly())->toBeFalse();
    $this->actingAs($user)->get(route('students.index'))->assertOk();
});

it('shares one login throttle however a phone number is typed', function () {
    $parent = User::factory()->create(['email' => null, 'password' => 'Secret123x']);
    $parent->forceFill(['login_phone' => '+255712000111'])->save();
    $parent->assignRole('parent');
    foreach (range(1, 5) as $i) {
        $this->post(route('login'), ['email' => '0712 000 111', 'password' => 'wrong'.$i]);
    }

    $this->post(route('login'), ['email' => '+255712000111', 'password' => 'Secret123x'])->assertSessionHasErrors('email');
    expect(session('errors')->first('email'))->toContain('Too many')->and(auth()->check())->toBeFalse();
});

it('counts only a live invitation as open: not used, not revoked, not expired', function () {
    $live = PortalInvite::factory()->create();
    PortalInvite::factory()->create(['used_at' => now()]);
    PortalInvite::factory()->create(['revoked_at' => now(), 'revoked_reason' => 'cancelled']);
    PortalInvite::factory()->create(['expires_at' => now()->subMinute()]);

    expect(PortalInvite::open()->pluck('id')->all())->toBe([$live->id]);
});

it('throttles the public activation endpoint: the eleventh try in a minute is refused', function () {
    foreach (range(1, 10) as $i) {
        $this->post(route('portal.activate.store'), guardBody('WRONGCODE'.$i))->assertSessionHasErrors('code');
    }

    $this->post(route('portal.activate.store'), guardBody('WRONGCODE11'))->assertStatus(429);
});
