<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class TestDatabaseGuardTest extends TestCase
{
    public function test_the_suite_database_is_accepted(): void
    {
        $this->refuseNonTestDatabase();
        $this->assertMatchesRegularExpression('/_test(_\d+)?$/', (string) config('database.connections.'.config('database.default').'.database'));
    }

    public function test_parallel_database_names_are_accepted(): void
    {
        config(['database.connections.'.config('database.default').'.database' => 'amis_v2_test_1']);
        $this->refuseNonTestDatabase();
        $this->assertTrue(true);
    }

    #[DataProvider('unsafeNames')]
    public function test_names_not_ending_in_test_are_refused(string $name): void
    {
        config(['database.connections.'.config('database.default').'.database' => $name]);
        $this->expectException(RuntimeException::class);
        $this->refuseNonTestDatabase();
    }

    public static function unsafeNames(): array
    {
        return [
            'dev database' => ['amis_v2'],
            'test in the middle' => ['amis_v2_test_backup'],
            'no underscore' => ['amistest'],
            'suffix with letters' => ['amis_v2_test_x'],
            'empty' => [''],
            'sqlite memory' => [':memory:'],
        ];
    }
}
