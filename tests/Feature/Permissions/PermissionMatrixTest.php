<?php

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\MatrixFixture as Matrix;

// Matrix A: role x permission, and the completeness guard. Expected values: tests/Fixtures/permission-matrix.csv.

dataset('roles', fn () => collect(Matrix::roles())->mapWithKeys(fn (string $r) => [$r => [$r]])->all());

it('gives a role exactly the permissions in the fixture', function (string $role) {
    $user = User::factory()->create();
    $user->assignRole($role);
    $gate = Gate::forUser($user);

    $errors = [];
    foreach (Matrix::rows() as $row) {
        $key = $role.'|'.$row['permission'];
        if (isset(Matrix::KNOWN_DIVERGENCES[$key])) {
            continue;
        }
        $expected = $row[$role] === 'allow';
        if ($gate->allows($row['permission']) !== $expected) {
            $errors[] = $expected
                ? "{$role} must have {$row['permission']}"
                : "{$role} must NOT have {$row['permission']}";
        }
    }

    expect($errors)->toBe([]);
})->with('roles');

it('still diverges from the fixture where a finding is recorded (remove the entry once fixed)', function (string $key, string $reason) {
    [$role, $permission] = explode('|', $key);
    $user = User::factory()->create();
    $user->assignRole($role);
    $expected = collect(Matrix::rows())->firstWhere('permission', $permission)[$role] === 'allow';

    $this->assertNotSame($expected, Gate::forUser($user)->allows($permission), "{$key} now matches the fixture: delete it from KNOWN_DIVERGENCES. {$reason}");
})->with(fn () => collect(Matrix::KNOWN_DIVERGENCES)->map(fn ($reason, $key) => [$key, $reason])->all());

it('has the cell the fixture expects', function (string $key, string $reason) {
    [$role, $permission] = explode('|', $key);
    $user = User::factory()->create();
    $user->assignRole($role);
    $expected = collect(Matrix::rows())->firstWhere('permission', $permission)[$role] === 'allow';

    expect(Gate::forUser($user)->allows($permission))->toBe($expected, "{$key}: {$reason}");
})->with(fn () => collect(Matrix::KNOWN_DIVERGENCES)->map(fn ($reason, $key) => [$key, $reason])->all())
    ->skip('Finding F1: skipped, not passing. Seeder gives accountant guardians.manage; fixture (intended value) says deny. The owner decides.');

// ── Completeness guard ───────────────────────────────────────────────────────

it('lists every stored permission in the fixture and nothing else', function () {
    $stored = Permission::pluck('name')->sort()->values()->all();
    $fixture = collect(Matrix::permissions())->sort()->values()->all();

    $this->assertSame([], array_values(array_diff($stored, $fixture)), 'permission exists but is missing from the fixture: decide who holds it');
    $this->assertSame([], array_values(array_diff($fixture, $stored)), 'fixture lists a permission that does not exist');
    $this->assertSame(count($fixture), count(array_unique($fixture)), 'duplicate fixture row');
});

it('has a fixture column for every stored role and nothing else', function () {
    $stored = Role::pluck('name')->sort()->values()->all();
    $columns = collect(Matrix::roles())->sort()->values()->all();

    expect($stored)->toBe($columns)->and(count($columns))->toBe(14);
});

it('agrees with the catalog on pinned, admin-floor and two-factor keys', function (string $flag, string $catalogKey) {
    $catalog = collect(config("permissions_catalog.{$catalogKey}"))->sort()->values()->all();
    $fixture = collect(Matrix::flagged($flag))->sort()->values()->all();

    expect($catalog)->toBe($fixture);
})->with([
    'pinned' => ['pinned', 'pinned'],
    'admin floor' => ['admin_floor', 'admin_floor'],
    'two factor when granted' => ['two_factor_on_grant', 'two_factor_when_granted'],
]);

it('agrees with the catalog on the sensitive keys, except the two recorded in F2', function () {
    // F2: the catalog also marks staff.manage and staff.roles.assign_limited sensitive; the task 2.3 list does not name them.
    $extras = ['staff.manage', 'staff.roles.assign_limited'];
    $catalog = collect(config('permissions_catalog.sensitive'))->sort()->values()->all();
    $fixture = collect(Matrix::flagged('sensitive'))->merge($extras)->sort()->values()->all();

    expect($catalog)->toBe($fixture);
});

it('agrees with the catalog on which roles a leader may assign', function () {
    expect(config('permissions_catalog.limited_assignable_roles'))->toBe(Matrix::LIMITED_ASSIGNABLE);
});

it('keeps pinned and admin-floor permissions with their intended holders', function () {
    foreach (['trash.purge', 'sms.manage', 'roles.manage'] as $key) {
        expect(Matrix::holders($key))->toBe(['super_admin'], $key);
    }
    expect(Matrix::holders('permissions.user.manage'))->toBe(['super_admin', 'admin']);
    foreach (Matrix::flagged('admin_floor') as $key) {
        expect(Matrix::holders($key))->toBe(['super_admin', 'admin'], $key);
    }
    expect(Matrix::holders('trash.purge'))->not->toContain('admin');
    expect(Matrix::allowedFor('parent'))->toBe([]);
});

it('keeps the catalog module list equal to the stored permissions', function () {
    $listed = collect(config('permissions_catalog.modules'))->flatMap(fn ($m) => array_keys($m))->sort()->values()->all();

    expect($listed)->toBe(Permission::pluck('name')->sort()->values()->all());
});
