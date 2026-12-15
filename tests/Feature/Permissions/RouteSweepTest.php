<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\MatrixFixture as Matrix;
use Tests\Support\RouteSweep as Sweep;
use Tests\Support\World;

// Route sweep B: deny by default. Expected outcomes come from tests/Fixtures/route-abilities.php + permission-matrix.csv.

it('declares authorization for every named route and no route that does not exist', function () {
    $map = Sweep::map();
    $routes = Sweep::namedRoutes();

    expect(array_values(array_diff(array_keys($routes), array_keys($map['routes']))))
        ->toBe([], 'route missing from tests/Fixtures/route-abilities.php: declare who may use it')
        ->and(array_values(array_diff(array_keys($map['routes']), array_keys($routes))))
        ->toBe([], 'map lists a route that does not exist');
});

it('names every route behind auth, except the ones allow-listed by URI', function () {
    $unnamed = [];
    foreach (Route::getRoutes() as $route) {
        if ($route->getName() === null && in_array('auth', $route->gatherMiddleware(), true) && ! in_array($route->uri(), Sweep::map()['unnamed_authenticated_uris'], true)) {
            $unnamed[] = $route->uri();
        }
    }

    expect($unnamed)->toBe([]);
});

it('keeps every route with auth middleware out of the public kind', function () {
    $bad = [];
    foreach (Sweep::namedRoutes() as $name => $route) {
        $kind = Sweep::map()['routes'][$name]['kind'] ?? null;
        if ($kind === 'public' && in_array('auth', $route->gatherMiddleware(), true)) {
            $bad[] = $name;
        }
        if ($kind !== 'public' && $kind !== 'exempt' && ! in_array('auth', $route->gatherMiddleware(), true)) {
            $bad[] = $name.' has no auth middleware';
        }
    }

    expect($bad)->toBe([]);
});

/** Make the request inside a savepoint so a successful write does not change the world for the next route. */
function sweepRequest($test, string $name, Illuminate\Routing\Route $route, array $spec, World $world, ?User $user, bool $confirm = false): TestResponse
{
    $uri = route($name, Sweep::parameters($route, $world), false);
    $call = $user ? $test->actingAs($user) : $test;
    if ($confirm || ($spec['confirm'] ?? false)) {
        $call = $call->withSession(['auth.password_confirmed_at' => time()]);
    }

    DB::beginTransaction();
    try {
        return $call->call(Sweep::method($route), $uri, Sweep::body($spec, $world));
    } finally {
        DB::rollBack();
        // The registrar caches role->permission maps; only a role-level toggle can change them. Reloading after every request costs ~20 ms each.
        if ($name === 'identity.role-permissions.update') {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }
}

function sweepRoutesFor(string $label, callable $expectation, ?string $role, array $options = []): array
{
    $test = test();
    Queue::fake();
    Notification::fake();
    Mail::fake();
    config(['app.debug' => false]); // the debug error page costs ~100 ms per 403

    $level = in_array($role, ['head_of_secondary', 'deputy_lower_secondary', 'deputy_upper_secondary'], true) ? 'secondary' : 'primary';
    $world = new World($level);

    if (($options['guest'] ?? false) === true) {
        $user = null;
    } else {
        $user = $role !== null ? Sweep::userFor($role) : User::factory()->create();
        if ($role !== null) {
            $world->attach($user, $role);
        }
        if ($options['inactive'] ?? false) {
            $user->forceFill(['is_active' => false])->save();
        }
        if ($options['unverified'] ?? false) {
            $user->forceFill(['email_verified_at' => null])->save();
        }
    }

    $errors = [];
    foreach (Sweep::namedRoutes() as $name => $route) {
        $spec = Sweep::map()['routes'][$name];
        if (in_array($spec['kind'], ['public', 'exempt'], true)) {
            continue;
        }
        // Self-service routes answer the same whatever the role; one run per kind of account is enough (and password.confirm.store hashes).
        if (($options['only_verified'] ?? false) && ! Sweep::hasMiddleware($route, 'verified')) {
            continue;
        }
        if ($spec['kind'] === 'self' && ! ($options['self'] ?? false)) {
            continue;
        }
        $response = sweepRequest($test, $name, $route, $spec, $world, $user);
        $problem = $expectation($name, $route, $spec, $response);
        if ($problem !== null) {
            $errors[] = "{$label} {$name} [".Sweep::method($route)."]: {$problem} (got {$response->getStatusCode()})";
        }
    }

    return $errors;
}

dataset('sweep roles', fn () => collect(Matrix::roles())->mapWithKeys(fn ($r) => [$r => [$r]])->all());

/** The status rule for one route and one role, from the fixtures. Returns null when the response is as expected. */
function sweepVerdict(string $role, string $name, array $spec, $response): ?string
{
    $status = $response->getStatusCode();
    if (str_contains((string) $response->headers->get('Location'), '/login')) {
        return 'redirected to login';
    }
    if ($spec['kind'] === 'self') {
        $refused = in_array($role, $spec['refused_roles'] ?? [], true);

        return $refused ? ($status === 403 ? null : 'must be 403') : (in_array($status, [401, 403], true) ? 'self-service route refused' : null);
    }
    if (in_array($role, Sweep::allowedRoles($spec), true)) {
        return in_array($status, [401, 403], true) ? 'must be allowed' : null;
    }
    $pinned = Sweep::map()['known_divergences'][$name]['denied'] ?? null;

    return $status === ($pinned ?? 403) ? null : 'must be exactly '.($pinned ?? 403);
}

it('refuses a role without the ability and lets a role with it through', function (string $role) {
    $errors = sweepRoutesFor($role, fn (string $name, $route, array $spec, $response) => sweepVerdict($role, $name, $spec, $response), $role, ['self' => in_array($role, ['super_admin', 'admin', 'parent'], true)]);

    expect($errors)->toBe([]);
})->with('sweep roles');

it('gives a user with no role 403 on every protected route', function () {
    $errors = sweepRoutesFor('no-role', function (string $name, $route, array $spec, $response) {
        if ($spec['kind'] === 'self') {
            return in_array($response->getStatusCode(), [401, 403], true) ? 'self-service route refused' : null;
        }
        $pinned = Sweep::map()['known_divergences'][$name]['denied'] ?? 403;

        return $response->getStatusCode() === $pinned ? null : 'must be exactly '.$pinned;
    }, null, ['self' => true]);

    expect($errors)->toBe([]);
});

it('sends a deactivated user to login on every route', function () {
    $errors = sweepRoutesFor('deactivated', function (string $name, $route, array $spec, $response) {
        return $response->isRedirect(route('login')) ? null : 'must redirect to login';
    }, 'head_of_secondary', ['inactive' => true]);

    expect($errors)->toBe([]);
});

it('treats an unverified user exactly like a verified one today (finding F3: the verified middleware does nothing)', function () {
    // User does not implement MustVerifyEmail, so the "verified" middleware lets everyone through.
    $errors = sweepRoutesFor('unverified', fn (string $name, $route, array $spec, $response) => sweepVerdict('head_of_primary', $name, $spec, $response), 'head_of_primary', ['unverified' => true, 'only_verified' => true]);

    expect($errors)->toBe([]);
});

it('redirects an unverified user to verify-email on every verified route', function () {
    $errors = sweepRoutesFor('unverified', function (string $name, $route, array $spec, $response) {
        return ! Sweep::hasMiddleware($route, 'verified') || $response->isRedirect(route('verification.notice')) ? null : 'must redirect to verify-email';
    }, 'head_of_primary', ['unverified' => true]);

    expect($errors)->toBe([]);
})->skip('Finding F3: App\Models\User does not implement MustVerifyEmail, so "verified" is a no-op. Owner decides.');

it('answers a refused class-staff assignment with 403', function () {
    $world = new World('primary');
    $user = Sweep::userFor('accountant');
    $response = $this->actingAs($user)->post(route('class-staff.store', $world->schoolClass), ['user_id' => $world->teacher->id, 'role' => 'assistant']);

    $response->assertForbidden();
})->skip('Finding F4: ClassStaffController::store turns the refusal into a 302 redirect with an error message.');

it('sends a guest to login on every protected route', function () {
    $errors = sweepRoutesFor('guest', function (string $name, $route, array $spec, $response) {
        return $response->isRedirect(route('login')) ? null : 'must redirect to login';
    }, null, ['guest' => true]);

    expect($errors)->toBe([]);
});
