<?php

namespace Tests\Support;

use RuntimeException;

/**
 * Reads the hand-written permission matrix (tests/Fixtures/permission-matrix.csv).
 * Nothing here reads the seeder or config/permissions_catalog.php: the expectation must not come from the code under test.
 */
final class MatrixFixture
{
    /** Roles a section leader may assign or remove ([USER], task 2.2). */
    public const LIMITED_ASSIGNABLE = ['homeroom_teacher', 'assistant_teacher', 'subject_teacher'];

    /** Known divergences between the fixture and the application: "role|permission" => reason. Each one is a reported finding. */
    public const KNOWN_DIVERGENCES = [
        'accountant|guardians.manage' => 'F1: seeder gives the accountant guardians.manage; the accountant is read-only on students [USER Q1].',
    ];

    /** @var array<int, array<string, string>>|null */
    private static ?array $rows = null;

    /** @return array<int, array<string, string>> */
    public static function rows(): array
    {
        if (self::$rows !== null) {
            return self::$rows;
        }

        $handle = fopen(__DIR__.'/../Fixtures/permission-matrix.csv', 'r') ?: throw new RuntimeException('Missing permission-matrix.csv');
        $header = fgetcsv($handle, 0, ',', '"', '');
        $rows = [];
        while (($line = fgetcsv($handle, 0, ',', '"', '')) !== false) {
            $rows[] = array_combine($header, $line);
        }
        fclose($handle);

        return self::$rows = $rows;
    }

    /** @return string[] */
    public static function roles(): array
    {
        $header = array_keys(self::rows()[0]);

        return array_slice($header, 1, array_search('pinned', $header, true) - 1);
    }

    /** @return string[] */
    public static function permissions(): array
    {
        return array_column(self::rows(), 'permission');
    }

    /** @return string[] permissions the fixture says $role holds */
    public static function allowedFor(string $role): array
    {
        return array_column(array_filter(self::rows(), fn (array $r) => $r[$role] === 'allow'), 'permission');
    }

    /** @return string[] what $role really holds today: the fixture plus the divergences recorded as findings */
    public static function allowedForActual(string $role): array
    {
        $extra = [];
        foreach (array_keys(self::KNOWN_DIVERGENCES) as $key) {
            [$r, $permission] = explode('|', $key);
            if ($r === $role) {
                $extra[] = $permission;
            }
        }

        return array_values(array_unique(array_merge(self::allowedFor($role), $extra)));
    }

    /** @return string[] permissions whose $flag column is "yes" */
    public static function flagged(string $flag): array
    {
        return array_column(array_filter(self::rows(), fn (array $r) => $r[$flag] === 'yes'), 'permission');
    }

    /** @return string[] roles that hold $permission */
    public static function holders(string $permission): array
    {
        $row = collect(self::rows())->firstWhere('permission', $permission);

        return array_values(array_filter(self::roles(), fn (string $role) => $row[$role] === 'allow'));
    }

    /**
     * Role-change matrix (task 2.2 rules): "{action}|{actor}|{role}" => [kind => 'allow'|'deny'|'n/a'].
     * A trailing * in the CSV marks a PROPOSED cell (rule not stated in the task prompt); the star is stripped here.
     *
     * @return array<string, array<string, string>>
     */
    public static function roleChanges(): array
    {
        $handle = fopen(__DIR__.'/../Fixtures/role-change-matrix.csv', 'r') ?: throw new RuntimeException('Missing role-change-matrix.csv');
        $header = fgetcsv($handle, 0, ',', '"', '');
        $cells = [];
        while (($line = fgetcsv($handle, 0, ',', '"', '')) !== false) {
            $row = array_combine($header, $line);
            $key = $row['action'].'|'.$row['actor'].'|'.$row['role'];
            $cells[$key] = array_map(fn (string $v) => rtrim($v, '*'), array_slice($row, 3));
        }
        fclose($handle);

        return $cells;
    }
}
