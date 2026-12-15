<?php

namespace Tests;

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Read by RefreshDatabase::migrateFreshUsing(). The test database is migrated and seeded
     * once per run (RefreshDatabaseState), before the first test's transaction. Each test's
     * transaction then rolls back, so seeded roles and permissions are the baseline every test sees.
     */
    protected bool $seed = true;

    protected $seeder = RolesAndPermissionsSeeder::class;

    /**
     * setUpTraits() runs before RefreshDatabase::refreshDatabase(), so this guard fires before the first
     * migrate:fresh. It lives here, not in beforeRefreshingDatabase(): that hook is defined by the
     * RefreshDatabase trait, which overrides any copy in a parent class.
     */
    protected function setUpTraits()
    {
        $this->refuseNonTestDatabase();

        return parent::setUpTraits();
    }

    /** Accepts "..._test" and parallel names such as "..._test_1". */
    protected function refuseNonTestDatabase(): void
    {
        $connection = (string) config('database.default');
        $database = (string) config("database.connections.{$connection}.database");

        if (! preg_match('/_test(_\d+)?$/', $database)) {
            throw new RuntimeException(
                "Refusing to run tests: database '{$database}' on connection '{$connection}' must end in _test (or _test_<n>)."
            );
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }
}
