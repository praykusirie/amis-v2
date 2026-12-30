<?php

use App\Models\User;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Identity\Actions\IssuePortalInviteAction;
use App\Modules\Identity\Actions\LinkGuardianAction;
use App\Modules\Identity\Actions\UpdateGuardianAction;
use App\Modules\Identity\Models\Guardian;
use App\Modules\Identity\Models\PortalInvite;
use App\Modules\Identity\Notifications\PortalInviteNotification;
use Illuminate\Support\Facades\Notification;
use Inertia\Inertia;
use Tests\Support\RouteSweep as Sweep;
use Tests\Support\World;

// Parent portal identity (7a-1): invitations, activation, login by phone, and the parent-only default-deny.

function portalWorld(array $guardian = []): array
{
    $world = new World('primary');
    $world->guardian->update($guardian + ['email' => 'mama@example.test', 'phone_e164' => '+255712000111', 'phone' => '0712000111']);
    $admin = Sweep::userFor('admin');

    return [$world, $admin];
}

function issueCode(Guardian $guardian, User $actor): string
{
    return app(IssuePortalInviteAction::class)->execute($guardian, 'code', $actor)['secret'];
}

it('lists the guardians of the pupils the viewer may see, with their child count', function () {
    [$world, $admin] = portalWorld();

    $page = $this->actingAs($admin)->get(route('portal-access.index'))->assertOk()->viewData('page')['props'];

    expect($page['guardians']['data'])->toHaveCount(1)
        ->and($page['guardians']['data'][0]['children'])->toBe(1)
        ->and($page['counts']['all'])->toBe(1);
});

it('issues a code that is shown once and stored only as a keyed hash', function () {
    [$world, $admin] = portalWorld();

    $this->actingAs($admin)->post(route('guardians.portal-invites.store', $world->guardian), ['channel' => 'code'])
        ->assertRedirect()->assertSessionHas('portal_invite');
    $code = session('portal_invite')['code'];
    $invite = PortalInvite::firstOrFail();

    expect($invite->token_hash)->not->toBe($code)->and($invite->token_hash)->toBe(PortalInvite::hashSecret($code))
        ->and($code)->toHaveLength(8)
        ->and(json_encode(AuditEvent::where('action', 'portal.invite_issued')->get()->toArray()))->not->toContain($code)->not->toContain('mama@example.test')->not->toContain('+255712000111');
});

it('opens an account by code with a phone number written another way, and the parent chooses the password', function () {
    [$world, $admin] = portalWorld();
    $code = issueCode($world->guardian, $admin);

    $this->post(route('portal.activate.store'), ['identifier' => '0712 000 111', 'code' => strtolower($code), 'password' => 'Secret123x', 'password_confirmation' => 'Secret123x'])
        ->assertRedirect(route('portal.home'));

    $user = User::where('login_phone', '+255712000111')->firstOrFail();
    expect($user->hasRole('parent'))->toBeTrue()->and($user->isPortalOnly())->toBeTrue()
        ->and($user->email)->toBe('mama@example.test')->and($user->email_verified_at)->toBeNull()
        ->and($world->guardian->fresh()->user_id)->toBe($user->id)
        ->and(PortalInvite::first()->used_at)->not->toBeNull();
    $this->assertAuthenticatedAs($user);
});

it('cannot use a code twice, after it expired, or after the contact was edited', function () {
    [$world, $admin] = portalWorld();
    $body = fn (string $code) => ['identifier' => '+255712000111', 'code' => $code, 'password' => 'Secret123x', 'password_confirmation' => 'Secret123x'];

    $expired = issueCode($world->guardian, $admin);
    PortalInvite::query()->update(['expires_at' => now()->subMinute()]);
    $this->post(route('portal.activate.store'), $body($expired))->assertSessionHasErrors('code');

    $edited = issueCode($world->guardian, $admin);
    app(UpdateGuardianAction::class)->execute($world->guardian->fresh(), ['full_name' => 'Pat Doe', 'phone' => '0712000999', 'email' => 'mama@example.test', 'preferred_channel' => 'sms'], $admin);
    expect(PortalInvite::open()->count())->toBe(0);
    $this->post(route('portal.activate.store'), $body($edited))->assertSessionHasErrors('code');
    expect(User::where('login_phone', '+255712000111')->exists())->toBeFalse();

    $world->guardian->update(['phone_e164' => '+255712000111']);
    $once = issueCode($world->guardian->fresh(), $admin);
    $this->post(route('portal.activate.store'), $body($once))->assertRedirect();
    auth()->logout();
    $this->post(route('portal.activate.store'), $body($once))->assertSessionHasErrors('code');
});

it('locks a code after five wrong guesses, even for the right code', function () {
    [$world, $admin] = portalWorld();
    $code = issueCode($world->guardian, $admin);
    $bad = ['identifier' => '+255712000111', 'code' => 'WRONGCODE', 'password' => 'Secret123x', 'password_confirmation' => 'Secret123x'];

    foreach (range(1, 5) as $i) {
        $this->post(route('portal.activate.store'), $bad)->assertSessionHasErrors('code');
    }
    expect(PortalInvite::first()->attempts)->toBe(5);
    $this->post(route('portal.activate.store'), ['code' => $code] + $bad)->assertSessionHasErrors('code');
    expect(User::where('login_phone', '+255712000111')->exists())->toBeFalse();
});

it('refuses an invite when the email belongs to a staff account, or another guardian record uses the contact', function () {
    [$world, $admin] = portalWorld();
    User::factory()->create(['email' => 'mama@example.test']);
    expect(fn () => issueCode($world->guardian, $admin))->toThrow(Exception::class, 'already belongs');

    User::where('email', 'mama@example.test')->delete();
    Guardian::factory()->create(['email' => 'mama@example.test']);
    expect(fn () => issueCode($world->guardian, $admin))->toThrow(Exception::class, 'Merge');
});

it('lets an admin link a guardian to an existing staff account, and refuses a head', function () {
    [$world, $admin] = portalWorld();
    $staff = User::factory()->create(['email' => 'mama@example.test']);
    $staff->assignRole('subject_teacher');
    $head = Sweep::userFor('head_of_primary');
    $world->attach($head, 'head_of_primary');

    $this->actingAs($head)->post(route('guardians.portal-link-staff', $world->guardian))->assertForbidden();
    $this->actingAs($admin)->post(route('guardians.portal-link-staff', $world->guardian))->assertRedirect();

    expect($world->guardian->fresh()->user_id)->toBe($staff->id)->and($staff->fresh()->isPortalOnly())->toBeFalse();
});

it('refuses staff who lack either right', function () {
    [$world] = portalWorld();
    $teacher = $world->teacher;
    $this->actingAs($teacher)->post(route('guardians.portal-invites.store', $world->guardian), ['channel' => 'code'])->assertForbidden();
    $this->actingAs($teacher)->get(route('portal-access.index'))->assertForbidden();
    $accountant = Sweep::userFor('accountant');
    $this->actingAs($accountant)->post(route('guardians.portal-invites.store', $world->guardian), ['channel' => 'code'])->assertForbidden();
    expect(PortalInvite::count())->toBe(0);
});

it('keeps email invitations off by default and sends only the link when switched on', function () {
    [$world, $admin] = portalWorld();
    Notification::fake();
    expect(fn () => app(IssuePortalInviteAction::class)->execute($world->guardian, 'email', $admin))->toThrow(Exception::class, 'switched off');

    config(['portal.invite_email' => true]);
    $result = app(IssuePortalInviteAction::class)->execute($world->guardian, 'email', $admin);
    Notification::assertSentOnDemand(PortalInviteNotification::class);

    $this->get(route('portal.activate.link', $result['secret']))->assertOk();
    $this->post(route('portal.activate.store'), ['token' => $result['secret'], 'password' => 'Secret123x', 'password_confirmation' => 'Secret123x'])->assertRedirect();
    expect(User::where('email', 'mama@example.test')->firstOrFail()->email_verified_at)->not->toBeNull();
});

it('signs in by phone in any written form and by email, with one generic failure', function () {
    $parent = User::factory()->create(['email' => null, 'password' => 'Secret123x']);
    $parent->forceFill(['login_phone' => '+255712000111'])->save();
    $parent->assignRole('parent');

    foreach (['0712000111', '+255 712 000 111', '255712000111'] as $form) {
        $this->post(route('login'), ['email' => $form, 'password' => 'Secret123x'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($parent);
        auth()->logout();
    }
    $this->post(route('login'), ['email' => '0712000111', 'password' => 'wrong'])->assertSessionHasErrors('email');
    $this->post(route('login'), ['email' => '0799999999', 'password' => 'wrong'])->assertSessionHasErrors('email');
    expect($parent->fresh()->last_login_at)->not->toBeNull();

    $staff = User::factory()->create(['password' => 'Secret123x']);
    $this->post(route('login'), ['email' => $staff->email, 'password' => 'Secret123x'])->assertRedirect(route('dashboard'));
});

it('confines a parent-only account to the portal routes', function () {
    $parent = User::factory()->create();
    $parent->assignRole('parent');

    $this->actingAs($parent)->get(route('dashboard'))->assertRedirect(route('portal.home'));
    $this->actingAs($parent)->get('/')->assertRedirect(route('portal.home'));
    $this->actingAs($parent)->get(route('parent.report-cards.index'))->assertOk();
    $this->actingAs($parent)->get(route('password.edit'))->assertOk();
    $this->actingAs($parent)->get(route('students.index'))->assertForbidden();
    $this->actingAs($parent)->get(route('search.index'))->assertForbidden();
    $this->actingAs($parent)->get(route('portal-access.index'))->assertForbidden();
});

it('does not confine a staff member who is also a guardian', function () {
    $staff = User::factory()->create();
    $staff->assignRole('subject_teacher');
    Guardian::factory()->create(['user_id' => $staff->id]);

    expect($staff->isPortalOnly())->toBeFalse();
    $this->actingAs($staff)->get(route('dashboard'))->assertOk();
});

it('records a trail when a child is linked to a guardian who can already sign in', function () {
    [$world, $admin] = portalWorld();
    $world->guardian->update(['user_id' => User::factory()->create()->id]);

    app(LinkGuardianAction::class)->execute($world->student, $world->guardian->fresh(), [], $admin);

    expect(AuditEvent::where('action', 'portal.child_linked')->count())->toBe(1);
});

it('never sends from a real mailer outside production, nor to a placeholder address in production', function () {
    [$world, $admin] = portalWorld();
    Notification::fake();
    config(['portal.invite_email' => true, 'mail.default' => 'smtp']);

    expect(fn () => app(IssuePortalInviteAction::class)->execute($world->guardian, 'email', $admin))->toThrow(Exception::class, 'not sent from this environment');

    app()->detectEnvironment(fn () => 'production');
    expect(fn () => app(IssuePortalInviteAction::class)->execute($world->guardian, 'email', $admin))->toThrow(Exception::class, 'placeholder');

    Notification::assertNothingSent();
    expect(PortalInvite::count())->toBe(0);
});

it('revokes the invitation and says so when the email cannot be sent', function () {
    [$world, $admin] = portalWorld();
    config(['portal.invite_email' => true]);
    Notification::shouldReceive('route')->andThrow(new RuntimeException('smtp down'));

    expect(fn () => app(IssuePortalInviteAction::class)->execute($world->guardian, 'email', $admin))->toThrow(Exception::class, 'could not be sent');

    $invite = PortalInvite::firstOrFail();
    expect($invite->revoked_reason)->toBe('send_failed')->and(PortalInvite::open()->count())->toBe(0);
});

it('keeps the activation pages out of caches and out of the Referer header', function () {
    $this->get(route('portal.activate.link', 'sometoken'))
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertHeader('Cache-Control', 'no-store, private');
    $this->post(route('portal.activate.store'), ['identifier' => '0712000111', 'code' => 'WRONGCODE', 'password' => 'Secret123x', 'password_confirmation' => 'Secret123x'])
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertHeader('Cache-Control', 'no-store, private');
});

it('never creates an account from a failed, revoked or already used invitation, and a second accept makes no second user', function () {
    [$world, $admin] = portalWorld();
    $body = fn (string $code, string $pw = 'Secret123x') => ['identifier' => '0712000111', 'code' => $code, 'password' => $pw, 'password_confirmation' => $pw];

    $revoked = issueCode($world->guardian, $admin);
    PortalInvite::query()->update(['revoked_at' => now(), 'revoked_reason' => 'cancelled']);
    $this->post(route('portal.activate.store'), $body($revoked))->assertSessionHasErrors('code');
    $this->post(route('portal.activate.store'), $body('WRONGCODE'))->assertSessionHasErrors('code');
    expect(User::where('login_phone', '+255712000111')->count())->toBe(0);

    $code = issueCode($world->guardian, $admin);
    $this->post(route('portal.activate.store'), $body($code))->assertRedirect();
    auth()->logout();
    $this->post(route('portal.activate.store'), $body($code, 'Another456y'))->assertSessionHasErrors('code');
    expect(User::where('login_phone', '+255712000111')->count())->toBe(1);
});

it('lets a parent-only account without an email open its allowed pages', function () {
    $parent = User::factory()->create(['email' => null]);
    $parent->forceFill(['login_phone' => '+255712000111'])->save();
    $parent->assignRole('parent');

    foreach (['parent.report-cards.index', 'profile.edit', 'password.edit', 'appearance'] as $name) {
        $this->actingAs($parent)->get(route($name))->assertOk();
    }
    $this->actingAs($parent)->patch(route('profile.update'), ['name' => 'Pat Doe'])->assertSessionHasNoErrors();
    expect($parent->fresh()->email)->toBeNull();
});

it('answers a parent-only account with 403 on a staff read and on a write, including partial reloads', function () {
    $parent = User::factory()->create();
    $parent->assignRole('parent');
    $world = new World('primary');

    $this->actingAs($parent)->get(route('students.index'))->assertForbidden();
    $this->actingAs($parent)->get(route('students.show', $world->student))->assertForbidden();
    $this->actingAs($parent)->get(route('search.index', ['q' => 'a']))->assertForbidden();
    $this->actingAs($parent)->get(route('reports.exports.index'))->assertForbidden();
    $this->actingAs($parent)->get(route('students.photo', $world->student))->assertForbidden();
    $this->actingAs($parent)->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) Inertia::getVersion(), 'X-Inertia-Partial-Component' => 'students/index', 'X-Inertia-Partial-Data' => 'students'])
        ->get(route('students.index'))->assertForbidden();

    $this->actingAs($parent)->delete(route('profile.photo.destroy'))->assertForbidden();
    $this->actingAs($parent)->post(route('students.photo.update', $world->student))->assertForbidden();
    $this->actingAs($parent)->post(route('guardians.portal-invites.store', $world->guardian), ['channel' => 'code'])->assertForbidden();
});
