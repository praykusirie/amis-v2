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
        if (is_link($path)) {
            throw new LegacyRefused('REVIEW_FILE_IS_A_LINK');
        }
        if (is_file($path)) {
            try {
                $filled = array_filter(self::read($path)['rows'], fn ($r) => trim((string) ($r['decision'] ?? '')) !== '');
            } catch (LegacyRefused) {
                $filled = [];
            }
            if ($filled !== []) {
                throw new LegacyRefused('REVIEW_FILE_HAS_DECISIONS (move or rename it, a dry run would overwrite what you signed)');
            }
        }
        $h = fopen($path, 'wb');
        fwrite($h, "# plan-hash={$hash}\n");
        fputcsv($h, $columns);
        foreach ($rows as $row) {
            $row['key'] = isset($row['key']) ? self::displayKey($row['kind'] ?? '', $row['key']) : '';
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

    /**
     * [13b L1] The key a person sees: a letter first, then only lowercase letters, digits and hyphens, so a spreadsheet
     * cannot read it as a time, a date or a number ("48:16" shows as "merge-48-16"). The plan hash keeps using the key as the step built it.
     */
    public static function displayKey(string $kind, string $key): string
    {
        if (preg_match('/^[a-z][a-z0-9-]*$/', $key) === 1) {
            return $key;
        }

        return trim(strtolower(preg_replace('/[^A-Za-z0-9]+/', '-', $kind.'-'.$key)), '-');
    }

    /** Excel turns "48:16" into "48:16:00". */
    private static function undoTime(string $key): string
    {
        return preg_match('/^(\d+):(\d+):00$/', $key, $m) === 1 ? "{$m[1]}:{$m[2]}" : $key;
    }

    /**
     * Matches the rows of a sign-off file to the plan. A key may be written in the new form, the old form or the time-mangled form.
     * Kinds in $freeKinds are rows a person adds by hand (a manual merge "48:16" or "merge-manual-48-16").
     *
     * @param  list<array<string, string>>  $fileRows
     * @param  list<array<string, string>>  $planRows
     * @param  list<string>  $freeKinds
     * @return array{decisions: array<string, string>, unknown: int}
     */
    public static function decisions(array $fileRows, array $planRows, array $freeKinds = []): array
    {
        $known = [];
        foreach ($planRows as $p) {
            $known[$p['kind']][$p['key']] = $p['key'];
            $known[$p['kind']][self::displayKey($p['kind'], $p['key'])] = $p['key'];
        }
        $out = [];
        $unknown = 0;
        foreach ($fileRows as $row) {
            $kind = trim($row['kind'] ?? '');
            $raw = trim($row['key'] ?? '');
            $key = $known[$kind][$raw] ?? $known[$kind][self::undoTime($raw)] ?? null;
            if ($key === null && in_array($kind, $freeKinds, true)) {
                $t = self::undoTime($raw);
                $low = strtolower($raw);
                $key = preg_match('/^\d+:\d+$/', $t) === 1 ? $t : (preg_match('/^merge-manual-(\d+)-(\d+)$/', $low, $m) === 1 ? "{$m[1]}:{$m[2]}" : null);
            }
            if ($key === null) {
                $unknown++;

                continue;
            }
            $out["{$kind}|{$key}"] = strtolower(trim($row['decision'] ?? ''));
        }
        if ($unknown > 0) {
            throw new LegacyRefused("SIGNOFF_UNKNOWN_KEY {$unknown}");
        }

        return ['decisions' => $out, 'unknown' => 0];
    }

    /**
     * Every plan row of $kind needs one of $valid as decision, or the sign-off is refused with the kind, the count and the keys.
     *
     * @param  array<string, string>  $decisions
     * @param  list<array<string, string>>  $planRows
     * @param  list<string>  $valid
     */
    public static function requireDecisions(array $decisions, array $planRows, string $kind, array $valid): void
    {
        $missing = [];
        foreach ($planRows as $p) {
            if ($p['kind'] === $kind && ! in_array($decisions["{$kind}|{$p['key']}"] ?? '', $valid, true)) {
                $missing[] = self::displayKey($kind, $p['key']);
            }
        }
        if ($missing !== []) {
            throw new LegacyRefused("SIGNOFF_INCOMPLETE {$kind} ".count($missing).' ['.implode(', ', array_slice($missing, 0, 40)).(count($missing) > 40 ? ', ...' : '').']');
        }
    }

    /**
     * Accepts LF, CRLF and CR-only line endings, a UTF-8 BOM and a semicolon delimiter (a spreadsheet may save any of them).
     *
     * @return array{hash: string, rows: list<array<string, string>>}
     */
    public static function read(string $path): array
    {
        if (! is_file($path)) {
            throw new LegacyRefused('SIGNOFF_NOT_FOUND');
        }
        $raw = (string) file_get_contents($path);
        $raw = (string) preg_replace('/^\xEF\xBB\xBF/', '', $raw);
        $raw = str_replace(["\r\n", "\r"], "\n", $raw);
        [$first, $rest] = array_pad(explode("\n", $raw, 2), 2, '');
        if (! preg_match('/^"?# plan-hash=([0-9a-f]{40})/', ltrim($first), $m)) {
            throw new LegacyRefused('SIGNOFF_NO_HASH');
        }
        $head = (string) strtok($rest, "\n");
        $delimiter = substr_count($head, ';') > substr_count($head, ',') ? ';' : ',';
        $h = fopen('php://temp', 'r+b');
        fwrite($h, $rest);
        rewind($h);
        $cols = array_map(fn ($c) => trim((string) $c), fgetcsv($h, 0, $delimiter) ?: []);
        $rows = [];
        while (($r = fgetcsv($h, 0, $delimiter)) !== false) {
            if ($r === [null] || count(array_filter($r, fn ($c) => trim((string) $c) !== '')) === 0) {
                continue;
            }
            $rows[] = array_combine($cols, array_slice(array_pad(array_map(fn ($c) => (string) $c, $r), count($cols), ''), 0, count($cols)));
        }
        fclose($h);

        return ['hash' => $m[1], 'rows' => $rows];
    }
}
