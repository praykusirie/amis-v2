<?php

namespace App\Modules\Legacy\Support;

/** Text rules the legacy tools already learned. Pure functions, no I/O. */
class Text
{
    private const HONORIFIC = '/^(mr|mrs|ms|miss|dr|prof|rev|pastor|capt|coach)(\.\s*|\s+)/i';

    /** @var array<int, int>|null code point => Windows-1252 byte */
    private static ?array $cp1252 = null;

    /** [V1:tools/fix_mojibake.php:114-161] runs of 2+ non-ASCII characters, repaired only to a valid different string. */
    public static function repairMojibake(string $text): string
    {
        for ($pass = 0; $pass < 4; $pass++) {
            $changed = false;
            $out = preg_replace_callback('/[^\x00-\x7F]{2,}/u', function (array $m) use (&$changed): string {
                $fixed = self::repairRun($m[0]);
                if ($fixed === null) {
                    return $m[0];
                }
                $changed = true;

                return $fixed;
            }, $text);
            if ($out === null) {
                return $text;
            }
            $text = $out;
            if (! $changed) {
                break;
            }
        }

        return $text;
    }

    private static function repairRun(string $run): ?string
    {
        $map = self::cp1252();
        $bytes = '';
        foreach (mb_str_split($run, 1, 'UTF-8') as $c) {
            $cp = mb_ord($c, 'UTF-8');
            if (! array_key_exists($cp, $map)) {
                return null;
            }
            $bytes .= chr($map[$cp]);
        }
        if (! mb_check_encoding($bytes, 'UTF-8')) {
            return null;
        }

        return ($bytes === $run || $bytes === '') ? null : $bytes;
    }

    /** @return array<int, int> */
    private static function cp1252(): array
    {
        if (self::$cp1252 !== null) {
            return self::$cp1252;
        }
        $map = [];
        for ($b = 0; $b <= 0xFF; $b++) {
            $map[$b] = $b;
        }
        foreach ([0x80 => 0x20AC, 0x82 => 0x201A, 0x83 => 0x0192, 0x84 => 0x201E, 0x85 => 0x2026, 0x86 => 0x2020, 0x87 => 0x2021,
            0x88 => 0x02C6, 0x89 => 0x2030, 0x8A => 0x0160, 0x8B => 0x2039, 0x8C => 0x0152, 0x8E => 0x017D, 0x91 => 0x2018,
            0x92 => 0x2019, 0x93 => 0x201C, 0x94 => 0x201D, 0x95 => 0x2022, 0x96 => 0x2013, 0x97 => 0x2014, 0x98 => 0x02DC,
            0x99 => 0x2122, 0x9A => 0x0161, 0x9B => 0x203A, 0x9C => 0x0153, 0x9E => 0x017E, 0x9F => 0x0178] as $byte => $cp) {
            unset($map[$byte]);
            $map[$cp] = $byte;
        }

        return self::$cp1252 = $map;
    }

    public static function clean(?string $s): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', self::repairMojibake((string) $s)));
    }

    /** "Ms. Malkia Godwin" and "Ms.Mercy" lose the honorific; "Mshana" does not. */
    public static function stripHonorific(string $name): string
    {
        return trim((string) preg_replace(self::HONORIFIC, '', self::clean($name)));
    }

    public static function personKey(string $name): string
    {
        return mb_strtolower(self::stripHonorific($name));
    }

    public static function surname(string $name): string
    {
        $parts = preg_split('/\s+/u', self::stripHonorific($name)) ?: [];

        return mb_strtolower((string) end($parts));
    }

    /** @return array{0: string, 1: string}|null [first, last]; last word is the last name */
    public static function splitName(string $full): ?array
    {
        $parts = preg_split('/\s+/u', self::clean($full), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (count($parts) < 2) {
            return null;
        }
        $last = array_pop($parts);

        return [implode(' ', $parts), $last];
    }

    /** d digit, a letter, _ space, - dash, x anything else; cut at $max. Safe to print: it never shows the value. */
    public static function shape(string $value, int $max = 30): string
    {
        return mb_substr((string) preg_replace_callback('/./us', fn ($m) => match (true) {
            ctype_digit($m[0]) => 'd',
            preg_match('/^\p{L}$/u', $m[0]) === 1 => 'a',
            $m[0] === ' ' => '_',
            $m[0] === '-' => '-',
            default => 'x',
        }, $value), 0, $max);
    }

    public static function wordCount(string $full): int
    {
        return count(preg_split('/\s+/u', self::clean($full), -1, PREG_SPLIT_NO_EMPTY) ?: []);
    }

    /**
     * [PRIMARY:Migrationdata.js:702-705]
     *
     * @return list<string>
     */
    public static function tokens(string $s): array
    {
        $s = mb_strtoupper(str_replace(["'", '’', '`'], '', $s));
        $s = trim((string) preg_replace('/[^A-Z0-9]+/', ' ', $s));

        return $s === '' ? [] : explode(' ', $s);
    }

    /** [PRIMARY:Migrationdata.js:707-709] same child whatever the order of the names */
    public static function nameKey(string $first, string $last): string
    {
        $t = self::tokens($first.' '.$last);
        sort($t);

        return implode(' ', $t);
    }

    /** [PRIMARY:Migrationdata.js:711-725] */
    public static function editDistance(string $a, string $b): int
    {
        return levenshtein(substr($a, 0, 255), substr($b, 0, 255));
    }

    /**
     * [PRIMARY:Migrationdata.js:569-583] why two children may be the same, or null.
     *
     * @param  list<string>  $tokensA
     * @param  list<string>  $tokensB
     */
    public static function similar(string $keyA, array $tokensA, ?string $dobA, string $keyB, array $tokensB, ?string $dobB): ?string
    {
        $common = count(array_intersect($tokensA, $tokensB));
        if ($common >= 2 && ($common === count($tokensA) || $common === count($tokensB))) {
            return 'NAME_SUBSET';
        }
        if (strlen($keyA) >= 10 && strlen($keyB) >= 10 && self::editDistance($keyA, $keyB) <= 2) {
            return 'NAME_CLOSE';
        }
        if ($dobA !== null && $dobA === $dobB && $common >= 1) {
            return 'SAME_DOB_SHARED_NAME';
        }

        return null;
    }
}
