<?php

namespace Tests\Support;

use App\Models\User;
use App\Modules\Identity\Services\EffectivePermissionService;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Spatie\Permission\Models\Role;

/** Helpers for the deny-by-default route sweep. Expected outcomes come from tests/Fixtures/*, never from the routes' own code. */
final class RouteSweep
{
    /** @return array{unnamed_authenticated_uris: string[], routes: array<string, array<string, mixed>>} */
    public static function map(): array
    {
        return self::$map ??= require __DIR__.'/../Fixtures/route-abilities.php';
    }

    /** @var array<string, mixed>|null */
    private static ?array $map = null;

    /** @var array<string, Route>|null */
    private static ?array $routes = null;

    /** @return array<string, Route> every route that is not a framework/vendor-internal route, keyed by name */
    public static function namedRoutes(): array
    {
        if (self::$routes !== null) {
            return self::$routes;
        }
        $routes = [];
        foreach (RouteFacade::getRoutes() as $route) {
            $name = $route->getName();
            if ($name !== null && ! str_starts_with($name, 'storage.') && ! str_starts_with($name, 'sanctum.') && ! str_starts_with($name, 'ignition.')
                && ! str_starts_with($name, 'debugbar.') && ! str_starts_with($name, 'boost.') && ! str_starts_with($name, 'horizon.')) {
                $routes[$name] = $route;
            }
        }

        return self::$routes = $routes;
    }

    /** @return string[] roles allowed to use the route according to the fixtures */
    public static function allowedRoles(array $spec): array
    {
        if (isset($spec['roles'])) {
            return $spec['roles'];
        }
        $roles = MatrixFixture::roles();
        if (isset($spec['any'])) {
            return array_values(array_filter($roles, fn (string $r) => array_intersect($spec['any'], MatrixFixture::allowedForActual($r)) !== []));
        }

        return array_values(array_filter($roles, fn (string $r) => array_diff($spec['all'], MatrixFixture::allowedForActual($r)) === []));
    }

    public static function method(Route $route): string
    {
        return collect($route->methods())->first(fn (string $m) => ! in_array($m, ['HEAD', 'OPTIONS'], true));
    }

    public static function hasMiddleware(Route $route, string $name): bool
    {
        return in_array($name, $route->gatherMiddleware(), true);
    }

    /** @return array<string, mixed> */
    public static function parameters(Route $route, World $world): array
    {
        $values = [];
        foreach ($route->parameterNames() as $name) {
            $values[$name] = match ($name) {
                'staff' => $world->teacher,
                'role' => $world->role,
                'section' => $world->section,
                'academicYear' => $world->academicYear,
                'term' => $world->term,
                'levelTerm' => $world->levelTerm,
                'yearGroup' => $world->yearGroup,
                'schoolClass' => $world->schoolClass,
                'classStaff' => $world->classStaff,
                'teacherAssignment' => $world->teacherAssignment,
                'studentSubject' => $world->studentSubject,
                'student' => $world->student,
                'guardian' => $world->guardian,
                'leaveRequest' => $world->leaveRequest,
                'import' => $world->import,
                'subject' => $world->subject,
                'scheme' => $world->scheme,
                default => 'x',
            };
        }

        return $values;
    }

    /** @return array<string, mixed> */
    public static function body(array $spec, World $world): array
    {
        return self::resolve($spec['body'] ?? [], $world);
    }

    private static function resolve(mixed $value, World $world): mixed
    {
        if (is_array($value)) {
            return array_map(fn ($v) => self::resolve($v, $world), $value);
        }
        if (! is_string($value)) {
            return $value;
        }
        if (str_starts_with($value, '@')) {
            [$prop, $field] = explode('.', substr($value, 1));

            return $world->{$prop}->{$field};
        }
        if ($value === '#future') {
            return now()->addWeek()->format('Y-m-d');
        }
        if ($value === '#version.staff') {
            return app(EffectivePermissionService::class)->userVersion($world->teacher->fresh());
        }
        if ($value === '#version.role') {
            return app(EffectivePermissionService::class)->roleVersion(Role::findByName($world->role));
        }
        if (str_starts_with($value, '#uniq')) {
            return 'u'.bin2hex(random_bytes(5)).substr($value, 5);
        }

        return $value;
    }

    public static function userFor(string $role): User
    {
        $factory = in_array($role, ['super_admin', 'admin'], true) ? User::factory()->withConfirmedTwoFactor() : User::factory();
        $user = $factory->create();
        $user->assignRole($role);

        return $user;
    }
}
