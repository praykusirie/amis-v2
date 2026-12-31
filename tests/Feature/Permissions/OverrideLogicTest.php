<?php

use App\Models\User;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Identity\Actions\GrantPermissionAction;
use App\Modules\Identity\Actions\RemoveRoleAction;
use App\Modules\Identity\Actions\ResetUserPermissionsAction;
use App\Modules\Identity\Actions\RevokePermissionAction;
use App\Modules\Identity\Services\EffectivePermissionService;
use Database\Seeders\SectionSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\MatrixFixture as Matrix;
use Tests\Support\RoleMatrix;

// Override logic D (grant / revoke / reset / super_admin / deactivated) and the adversarial cases around access changes.

function ovUser(string $role, bool $twoFactor = false): User
{
    $factory = $twoFactor || in_array($role, ['super_admin', 'admin'], true) ? User::factory()->withConfirmedTwoFactor() : User::factory();
    $user = $factory->create();
    $user->assignRole($role);

    return $user;
}

function ovVersion(User $user): string
{
    return app(EffectivePermissionService::class)->userVersion($user->fresh());
}

function ovCan(User $user, string $permission): bool
{
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return Gate::forUser($user->fresh())->allows($permission);
}

function ovGrant($test, User $actor, User $target, array $body = [], bool $confirm = true)
{
    $call = $test->actingAs($actor);
    if ($confirm) {
        $call = $call->withSession(['auth.password_confirmed_at' => time()]);
    }

    return $call->post(route('identity.user-permissions.grant', $target), $body + ['version' => ovVersion($target)]);
}

const OV_REASON = 'Cover for the exams office';

// ── D: overrides ─────────────────────────────────────────────────────────────

it('lets a per-user grant add a permission the role lacks', function () {
    $accountant = ovUser('accountant');
    expect(ovCan($accountant, 'students.edit'))->toBeFalse();

    (new GrantPermissionAction)->execute(ovUser('admin'), $accountant, 'students.edit');

    expect(ovCan($accountant, 'students.edit'))->toBeTrue();
});

it('lets a per-user revoke remove a role default', function () {
    $head = ovUser('head_of_primary');
    expect(ovCan($head, 'students.view'))->toBeTrue();

    (new RevokePermissionAction)->execute(ovUser('admin'), $head, 'students.view', OV_REASON);

    expect(ovCan($head, 'students.view'))->toBeFalse()->and(ovCan($head, 'students.add'))->toBeTrue();
});

it('lets a revoke beat both the role default and a direct grant held at the same time', function () {
    $teacher = ovUser('subject_teacher');
    $teacher->givePermissionTo('students.edit');
    DB::table('user_permission_revokes')->insert(['user_id' => $teacher->id, 'permission_id' => Permission::findByName('students.edit')->id, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('user_permission_revokes')->insert(['user_id' => $teacher->id, 'permission_id' => Permission::findByName('results.save')->id, 'created_at' => now(), 'updated_at' => now()]);

    expect($teacher->fresh()->hasDirectPermission('students.edit'))->toBeTrue()
        ->and(ovCan($teacher, 'students.edit'))->toBeFalse('revoke must beat the direct grant')
        ->and(ovCan($teacher, 'results.save'))->toBeFalse('revoke must beat the role default');
});

it('restores the role defaults on reset and drops the extras', function () {
    $admin = ovUser('admin');
    $head = ovUser('head_of_primary');
    (new RevokePermissionAction)->execute($admin, $head, 'students.view', OV_REASON);
    (new GrantPermissionAction)->execute($admin, $head, 'sms.send', OV_REASON); // role default already; direct row is harmless
    (new GrantPermissionAction)->execute($admin, $head, 'planning.view');
    expect(ovCan($head, 'students.view'))->toBeFalse();

    (new ResetUserPermissionsAction)->execute($admin, $head, OV_REASON);

    expect(ovCan($head, 'students.view'))->toBeTrue()
        ->and(DB::table('user_permission_revokes')->where('user_id', $head->id)->count())->toBe(0);
});

it('ignores revokes for a super_admin', function () {
    $super = ovUser('super_admin');
    DB::table('user_permission_revokes')->insert(['user_id' => $super->id, 'permission_id' => Permission::findByName('students.view')->id, 'created_at' => now(), 'updated_at' => now()]);

    foreach (Matrix::permissions() as $permission) {
        expect(ovCan($super, $permission))->toBeTrue($permission);
    }
});

it('denies a deactivated user everywhere and keeps the rows', function (string $role) {
    $user = ovUser($role);
    $user->givePermissionTo('planning.view');
    DB::table('user_permission_revokes')->insert(['user_id' => $user->id, 'permission_id' => Permission::findByName('students.view')->id, 'created_at' => now(), 'updated_at' => now()]);
    $user->forceFill(['is_active' => false])->save();

    $allowed = array_values(array_filter(Matrix::permissions(), fn (string $p) => ovCan($user, $p)));

    expect($allowed)->toBe([])
        ->and($user->fresh()->getRoleNames()->all())->toBe([$role])
        ->and($user->fresh()->hasDirectPermission('planning.view'))->toBeTrue()
        ->and(DB::table('user_permission_revokes')->where('user_id', $user->id)->count())->toBe(1);
})->with(['super_admin', 'admin', 'head_of_secondary', 'homeroom_teacher']);

// ── Adversarial: crafted requests ─────────────────────────────────────────────

it('refuses a crafted grant of a pinned permission, from admin and from super_admin to a non-super_admin', function (string $actorRole, string $permission) {
    $target = ovUser('subject_teacher');
    $response = ovGrant($this, ovUser($actorRole), $target, ['permission' => $permission, 'reason' => OV_REASON]);

    expect(session('errors')?->has('permission') || $response->getStatusCode() === 403)->toBeTrue()
        ->and($target->fresh()->hasDirectPermission($permission))->toBeFalse();
})->with([
    'admin trash.purge' => ['admin', 'trash.purge'],
    'admin sms.manage' => ['admin', 'sms.manage'],
    'admin roles.manage' => ['admin', 'roles.manage'],
    'admin permissions.user.manage' => ['admin', 'permissions.user.manage'],
    'super_admin trash.purge to a teacher' => ['super_admin', 'trash.purge'],
    'super_admin sms.manage to a teacher' => ['super_admin', 'sms.manage'],
]);

it('refuses a role-level toggle of a pinned permission, on super_admin and on parent, and without a reason', function () {
    $super = ovUser('super_admin');
    $confirm = ['auth.password_confirmed_at' => time()];
    $role = Role::findByName('subject_teacher');
    $version = app(EffectivePermissionService::class)->roleVersion($role);
    $before = $role->permissions()->pluck('name')->sort()->values()->all();
    $superBefore = Role::findByName('super_admin')->permissions()->count();

    $this->actingAs($super)->withSession($confirm)->patch(route('identity.role-permissions.update', 'subject_teacher'), [
        'permissions' => [...$before, 'trash.purge'], 'reason' => OV_REASON, 'version' => $version,
    ]);
    $this->actingAs($super)->withSession($confirm)->patch(route('identity.role-permissions.update', 'subject_teacher'), [
        'permissions' => $before, 'reason' => 'short', 'version' => $version,
    ]);
    $this->actingAs($super)->withSession($confirm)->patch(route('identity.role-permissions.update', 'parent'), [
        'permissions' => ['students.view'], 'reason' => OV_REASON, 'version' => app(EffectivePermissionService::class)->roleVersion(Role::findByName('parent')),
    ]);
    $this->actingAs($super)->withSession($confirm)->patch(route('identity.role-permissions.update', 'super_admin'), [
        'permissions' => ['students.view'], 'reason' => OV_REASON, 'version' => app(EffectivePermissionService::class)->roleVersion(Role::findByName('super_admin')),
    ]);

    expect($role->fresh()->permissions()->pluck('name')->sort()->values()->all())->toBe($before)
        ->and(Role::findByName('parent')->permissions()->count())->toBe(0)
        ->and(Role::findByName('super_admin')->permissions()->count())->toBe($superBefore);

    $harmless = collect(config('permissions_catalog.sensitive'))->merge(config('permissions_catalog.pinned'))->merge($before)->pipe(fn ($skip) => Permission::pluck('name')->diff($skip)->first());
    // Control: the same request shape with a harmless permission succeeds, so the refusals above were about the pinned key.
    $this->actingAs($super)->withSession($confirm)->patch(route('identity.role-permissions.update', 'subject_teacher'), [
        'permissions' => [...$before, $harmless], 'reason' => OV_REASON, 'version' => $version,
    ])->assertSessionHasNoErrors();
    expect($role->fresh()->permissions()->pluck('name')->all())->toContain($harmless);
});

it('refuses a role toggle from anyone but super_admin', function (string $role) {
    $actor = ovUser($role);
    $before = Role::findByName('subject_teacher')->permissions()->count();

    $response = $this->actingAs($actor)->withSession(['auth.password_confirmed_at' => time()])->patch(route('identity.role-permissions.update', 'subject_teacher'), [
        'permissions' => [], 'reason' => OV_REASON, 'version' => 'x',
    ]);

    $response->assertForbidden();
    expect(Role::findByName('subject_teacher')->permissions()->count())->toBe($before);
})->with(['admin', 'head_of_primary', 'subject_teacher']);

it('needs a recent password confirmation to revoke, reset or grant a sensitive permission', function () {
    $admin = ovUser('admin');
    $target = ovUser('head_of_primary');

    $revoke = $this->actingAs($admin)->post(route('identity.user-permissions.revoke', $target), ['permission' => 'students.view', 'reason' => OV_REASON, 'version' => ovVersion($target)]);
    $reset = $this->actingAs($admin)->post(route('identity.user-permissions.reset', $target), ['reason' => OV_REASON, 'version' => ovVersion($target)]);
    $grant = ovGrant($this, $admin, ovUser('accountant'), ['permission' => 'sms.center', 'reason' => OV_REASON], confirm: false);

    expect($revoke->isRedirect(route('password.confirm')))->toBeTrue()
        ->and($reset->isRedirect(route('password.confirm')))->toBeTrue()
        ->and($grant->isRedirect(route('password.confirm')))->toBeTrue()
        ->and(DB::table('user_permission_revokes')->count())->toBe(0)
        ->and(User::role('accountant')->first()->hasDirectPermission('sms.center'))->toBeFalse();
});

it('needs a reason of ten characters for a sensitive grant and for a revoke', function () {
    $admin = ovUser('admin');
    $target = ovUser('accountant');

    ovGrant($this, $admin, $target, ['permission' => 'sms.center', 'reason' => 'too short']);
    ovGrant($this, $admin, $target, ['permission' => 'sms.center']);
    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])->post(route('identity.user-permissions.revoke', $target), ['permission' => 'students.view', 'reason' => 'short', 'version' => ovVersion($target)]);

    expect($target->fresh()->hasDirectPermission('sms.center'))->toBeFalse()
        ->and(DB::table('user_permission_revokes')->count())->toBe(0);

    ovGrant($this, $admin, $target, ['permission' => 'sms.center', 'reason' => OV_REASON]);
    expect($target->fresh()->hasDirectPermission('sms.center'))->toBeTrue();
});

it('makes the holder of a directly granted access-management permission set up two-factor', function () {
    $admin = ovUser('admin');
    $plain = ovUser('subject_teacher');
    $secured = ovUser('subject_teacher', twoFactor: true);

    foreach ([$plain, $secured] as $target) {
        ovGrant($this, $admin, $target, ['permission' => 'staff.manage', 'reason' => OV_REASON]);
    }

    expect($plain->fresh()->hasDirectPermission('staff.manage'))->toBeTrue();
    $this->actingAs($plain->fresh())->get(route('dashboard'))->assertRedirect(route('two-factor.index'));
    $this->actingAs($secured->fresh())->get(route('dashboard'))->assertOk();
});

it('refuses a deactivated actor with a valid session', function () {
    $admin = ovUser('admin');
    $target = ovUser('accountant');
    $admin->forceFill(['is_active' => false])->save();

    $response = ovGrant($this, $admin, $target, ['permission' => 'students.edit']);

    $response->assertRedirect(route('login'));
    expect($target->fresh()->hasDirectPermission('students.edit'))->toBeFalse();
});

it('does not apply a double submit twice and refuses a stale version', function () {
    $admin = ovUser('admin');
    $target = ovUser('accountant');
    $version = ovVersion($target);

    ovGrant($this, $admin, $target, ['permission' => 'students.edit', 'version' => $version]);
    $audits = AuditEvent::count();
    ovGrant($this, $admin, $target, ['permission' => 'students.edit', 'version' => $version]); // replay with the old token

    expect(DB::table('model_has_permissions')->where('model_id', $target->id)->count())->toBe(1)
        ->and(AuditEvent::count())->toBe($audits);
});

it('refuses malformed input without changing anything', function () {
    $admin = ovUser('admin');
    $target = ovUser('accountant');
    $before = ovVersion($target);

    ovGrant($this, $admin, $target, ['permission' => 'not.a.permission', 'reason' => OV_REASON]);
    ovGrant($this, $admin, $target, ['permission' => ['students.edit'], 'reason' => OV_REASON]);
    ovGrant($this, $admin, $target, ['permission' => 'Students.Edit', 'reason' => OV_REASON]);
    $this->actingAs($admin)->post(route('identity.user-roles.assign', $target), ['role' => 'Super_Admin', 'reason' => OV_REASON, 'version' => $before]);

    expect(ovVersion($target))->toBe($before);
});

it('keeps delegates away from admins, leaders, themselves and super_admin', function () {
    $delegate = ovUser('subject_teacher', twoFactor: true);
    $delegate->givePermissionTo('permissions.user.manage');
    $admin = ovUser('admin');
    $head = ovUser('head_of_primary');
    $deputy = ovUser('deputy_lower_secondary');
    $super = ovUser('super_admin');
    $teacher = ovUser('subject_teacher');
    $outcome = [];
    foreach (['admin' => $admin, 'head' => $head, 'deputy' => $deputy, 'super_admin' => $super, 'self' => $delegate] as $name => $target) {
        $outcome[$name] = ovGrant($this, $delegate, $target, ['permission' => 'planning.view'])->getStatusCode();
    }
    $allowed = ovGrant($this, $delegate, $teacher, ['permission' => 'planning.view']);

    expect(array_unique($outcome))->toBe(['admin' => 403])
        ->and($allowed->getStatusCode())->not->toBe(403)
        ->and($teacher->fresh()->hasDirectPermission('planning.view'))->toBeTrue()
        ->and($admin->fresh()->hasDirectPermission('planning.view'))->toBeFalse();
});

it('keeps an admin off super_admin, off themselves and off pinned grants', function () {
    $admin = ovUser('admin');
    $super = ovUser('super_admin');

    $onSuper = ovGrant($this, $admin, $super, ['permission' => 'students.edit']);
    $onSelf = ovGrant($this, $admin, $admin, ['permission' => 'students.edit']);

    expect($onSuper->getStatusCode())->toBe(403)->and($onSelf->getStatusCode())->toBe(403)
        ->and($admin->fresh()->hasDirectPermission('students.edit'))->toBeFalse();
});

it('does nothing for a sectionless leader and for someone else’s section', function () {
    (new SectionSeeder)->run();
    $teacher = ovUser('subject_teacher');
    $teacher->sections()->sync(RoleMatrix::sectionIds(['primary']));
    $sectionless = ovUser('head_of_primary');
    $wrongSection = ovUser('head_of_secondary');
    $wrongSection->sections()->sync(RoleMatrix::sectionIds(['igcse']));

    foreach ([$sectionless, $wrongSection] as $actor) {
        $this->actingAs($actor)->post(route('identity.user-roles.assign', $teacher), ['role' => 'homeroom_teacher', 'reason' => OV_REASON, 'version' => ovVersion($teacher)])->assertForbidden();
    }

    expect($teacher->fresh()->getRoleNames()->all())->toBe(['subject_teacher']);
});

it('never lets the last active super_admin lose the role, and does not count a deactivated one', function () {
    $super = ovUser('super_admin');
    $other = ovUser('super_admin');
    $other->forceFill(['is_active' => false])->save();

    expect(fn () => (new RemoveRoleAction)->execute($super, $super, 'super_admin', OV_REASON))->toThrow(InvalidArgumentException::class);
    expect($super->fresh()->hasRole('super_admin'))->toBeTrue();

    $other->forceFill(['is_active' => true])->save();
    (new RemoveRoleAction)->execute($super, $super, 'super_admin', OV_REASON);
    expect($super->fresh()->hasRole('super_admin'))->toBeFalse()->and($other->fresh()->hasRole('super_admin'))->toBeTrue();
});

it('needs a fresh password confirmation to assign admin', function () {
    $admin = ovUser('super_admin');
    $teacher = ovUser('subject_teacher');
    $body = ['role' => 'admin', 'reason' => OV_REASON, 'version' => ovVersion($teacher)];

    $without = $this->actingAs($admin)->post(route('identity.user-roles.assign', $teacher), $body);
    expect($without->isRedirect(route('password.confirm')))->toBeTrue()->and($teacher->fresh()->hasRole('admin'))->toBeFalse();

    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])->post(route('identity.user-roles.assign', $teacher), $body);
    expect($teacher->fresh()->hasRole('admin'))->toBeTrue();
});

it('keeps a granted staff.manage off admin and leader accounts', function () {
    $delegate = ovUser('subject_teacher', twoFactor: true);
    $delegate->givePermissionTo('staff.manage');

    foreach (['admin', 'head_of_primary'] as $role) {
        $target = ovUser($role);
        $this->actingAs($delegate)->patch(route('staff.update', $target), ['name' => 'Hijacked', 'email' => 'taken@example.test'])->assertForbidden();
    }
});
