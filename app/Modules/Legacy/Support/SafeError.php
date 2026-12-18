<?php

namespace App\Modules\Legacy\Support;

use Illuminate\Database\QueryException;
use Throwable;

/**
 * The one line a failed legacy command prints. A database message can carry the value that failed and the SQL carries bindings,
 * so for a database error only the exception class, the SQLSTATE, the driver error number and the table, constraint and column
 * names are printed. Names come from the driver's own message only (never the SQL), in backticks, and must look like an identifier.
 */
final class SafeError
{
    /** Driver codes whose message names the table or column in single quotes instead of backticks: 1054 column, 1146 table, 1048 and 1364 column. */
    private const QUOTED_NAMES = [1054, 1146, 1048, 1364];

    public static function describe(Throwable $e): string
    {
        $class = class_basename($e);
        if (! $e instanceof QueryException) {
            return "ERROR {$class}";
        }
        $info = $e->errorInfo ?? [];
        $state = preg_match('/^[0-9A-Z]{5}$/', (string) ($info[0] ?? $e->getCode())) === 1 ? (string) ($info[0] ?? $e->getCode()) : 'unknown';
        $driver = (int) ($info[1] ?? 0);

        return "ERROR {$class} SQLSTATE={$state} DRIVER={$driver} names=".(implode(',', self::names((string) ($info[2] ?? ''), $driver)) ?: 'none');
    }

    /** @return list<string> */
    private static function names(string $driverMessage, int $driver): array
    {
        // Text between single quotes can be a value ("Duplicate entry 'x'"), so it is dropped before backticks are read.
        $names = [];
        if (in_array($driver, self::QUOTED_NAMES, true)) {
            preg_match_all("/'([A-Za-z0-9_$.]{1,130})'/", $driverMessage, $m);
            foreach ($m[1] as $q) {
                array_push($names, ...explode('.', $q));
            }
        }
        $stripped = (string) preg_replace("/'[^']*'/", "''", $driverMessage);
        preg_match_all('/`([A-Za-z0-9_$]{1,64})`/', $stripped, $m);
        $names = array_merge($names, $m[1]);

        return array_slice(array_values(array_unique(array_filter($names, fn ($n) => $n !== ''))), 0, 8);
    }
}
