<?php

namespace App\Modules\Legacy\Support;

/**
 * What the probe may print. A value column with few distinct values (a label, a type) is printed as it is;
 * a column with many distinct values may hold names, so it is printed as a shape only.
 */
final class ProbeFormat
{
    /** Most distinct values a column may have and still count as a small set of labels. */
    public const ENUM_LIMIT = 12;

    private const SAFE = '/^[A-Za-z0-9 \/\-_.]{1,20}$/';

    /** One value as it may be printed: itself when the column is a small set of labels, otherwise its shape. */
    public static function token(string $raw, bool $enum): string
    {
        return $enum && preg_match(self::SAFE, $raw) === 1 ? '"'.$raw.'"' : 'shape:'.Text::shape($raw);
    }

    /**
     * @param  array<string, int>  $counts  raw value => count
     * @return array<string, int> printable key => count
     */
    public static function display(array $counts): array
    {
        $enum = count($counts) <= self::ENUM_LIMIT;
        $out = [];
        foreach ($counts as $raw => $n) {
            $key = self::token((string) $raw, $enum);
            $out[$key] = ($out[$key] ?? 0) + $n;
        }
        ksort($out);

        return $out;
    }

    /** @param  array<string, int>  $counts
     * @return list<string> */
    public static function histogram(string $name, array $counts): array
    {
        $lines = [];
        foreach (self::display($counts) as $key => $n) {
            $lines[] = "{$name} {$key} {$n}";
        }

        return $lines;
    }

    /** @param  list<int|string>  $ids */
    public static function ids(array $ids, int $max = 60): string
    {
        $shown = array_slice($ids, 0, $max);
        $more = count($ids) - count($shown);

        return implode(',', $shown).($more > 0 ? " (+{$more} more)" : '');
    }

    /** Only the lowercase-trimmed form is ever used to compare; nothing here is printed. */
    public static function key(?string $value): string
    {
        return mb_strtolower(trim((string) $value));
    }
}
