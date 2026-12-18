<?php

namespace App\Modules\Legacy\Support;

/**
 * CSV files for the human sign-off. They hold names, so they live only under --review-dir,
 * outside the repo, and are never printed.
 */
class ReviewFile
{
    public static function dir(?string $dir): string
    {
        if ($dir === null || $dir === '') {
            throw new LegacyRefused('REVIEW_DIR_MISSING');
        }
        $base = strtolower(str_replace('\\', '/', (string) realpath(base_path()))).'/';
        $wanted = strtolower(str_replace('\\', '/', $dir)).'/';
        if (str_starts_with($wanted, $base)) {
            throw new LegacyRefused('REVIEW_DIR_INSIDE_REPO');
        }
        $real = realpath($dir);
        if ($real === false) {
            if (! @mkdir($dir, 0700, true) && ! is_dir($dir)) {
                throw new LegacyRefused('REVIEW_DIR_UNWRITABLE');
            }
            $real = realpath($dir);
        }
        $base = realpath(base_path());
        if ($real === false || ($base !== false && str_starts_with(strtolower($real.DIRECTORY_SEPARATOR), strtolower($base.DIRECTORY_SEPARATOR)))) {
            throw new LegacyRefused('REVIEW_DIR_INSIDE_REPO');
        }

        return $real;
    }

    /**
     * @param  list<array<string, string>>  $rows
     * @param  list<string>  $columns
     */
    public static function write(string $dir, string $name, string $hash, array $rows, array $columns): string
    {
        $path = rtrim($dir, '\\/').DIRECTORY_SEPARATOR.$name;
        $h = fopen($path, 'wb');
        fwrite($h, "# plan-hash={$hash}\n");
        fputcsv($h, $columns);
        foreach ($rows as $row) {
            fputcsv($h, array_map(fn ($c) => in_array($c, ['kind', 'key', 'decision'], true) ? ($row[$c] ?? '') : self::safeCell($row[$c] ?? ''), $columns));
        }
        fclose($h);
        @chmod($path, 0600);

        return $path;
    }

    /** A spreadsheet runs a cell that starts with = + - @ as a formula, so those cells get a leading quote. */
    private static function safeCell(string $v): string
    {
        return $v !== '' && strpbrk($v[0], "=+-@\t\r") !== false ? "'".$v : $v;
    }

    /** @return array{hash: string, rows: list<array<string, string>>} */
    public static function read(string $path): array
    {
        if (! is_file($path)) {
            throw new LegacyRefused('SIGNOFF_NOT_FOUND');
        }
        $h = fopen($path, 'rb');
        $first = (string) fgets($h);
        if (! preg_match('/^# plan-hash=([0-9a-f]{40})/', $first, $m)) {
            fclose($h);
            throw new LegacyRefused('SIGNOFF_NO_HASH');
        }
        $cols = fgetcsv($h) ?: [];
        $rows = [];
        while (($r = fgetcsv($h)) !== false) {
            if ($r === [null]) {
                continue;
            }
            $rows[] = array_combine($cols, array_pad($r, count($cols), ''));
        }
        fclose($h);

        return ['hash' => $m[1], 'rows' => $rows];
    }
}
