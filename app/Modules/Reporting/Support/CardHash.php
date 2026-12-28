<?php

namespace App\Modules\Reporting\Support;

/**
 * The fingerprint of a card. The payload already holds the template key and version, the sha256 of every image used,
 * the settings printed (school name, motto, head names) and the footer text, so a change to any of them changes the hash.
 * It holds no print date, so the same card made on two days is the same version.
 */
final class CardHash
{
    /** @param  array<string, mixed>  $payload */
    public static function of(array $payload): string
    {
        return hash('sha256', (string) json_encode(self::sorted($payload), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION));
    }

    private static function sorted(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        $value = array_map(self::sorted(...), $value);
        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }
}
