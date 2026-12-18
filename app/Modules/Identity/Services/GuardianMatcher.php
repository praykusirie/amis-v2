<?php

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Models\Guardian;
use Illuminate\Support\Collection;

class GuardianMatcher
{
    /**
     * Normalise a phone number to Tanzania +255 format.
     * Spaces, dashes, dots and brackets are ignored. A leading 0, 255, +255 or 00255
     * followed by 9 digits, or a bare 9 digits starting with 6 or 7, becomes +255 and those 9 digits. A + or 00 followed by 8 to 15 digits (another country) becomes + and the digits. Anything else is returned trimmed, unchanged.
     */
    public static function normalisePhone(string $raw): string
    {
        $raw = trim($raw);

        // A bare 9-digit mobile (6xx or 7xx) lost its leading 0; other 9-digit values (landlines) stay as they are.
        if (preg_match('/^(?:(?:\+255|00255|255|0)(\d{9})|([67]\d{8}))$/', preg_replace('/[\s\-.()\[\]]/', '', $raw), $m)) {
            return '+255'.($m[2] ?? $m[1]);
        }

        // Another country: + or 00, then 8 to 15 digits.
        if (preg_match('/^(?:\+|00)(\d{8,15})$/', preg_replace('/[\s\-.()\[\]]/', '', $raw), $m)) {
            return '+'.$m[1];
        }

        return $raw;
    }

    public static function normaliseEmail(string $raw): string
    {
        return strtolower(trim($raw));
    }

    /**
     * Find guardians whose normalised phone or email matches the given values.
     *
     * @return Collection<int, Guardian>
     */
    public static function findMatches(?string $phone = null, ?string $email = null): Collection
    {
        if (empty($phone) && empty($email)) {
            return collect();
        }

        return Guardian::query()
            ->where(function ($q) use ($phone, $email) {
                if (! empty($phone)) {
                    $q->orWhere('phone_e164', self::normalisePhone($phone));
                }
                if (! empty($email)) {
                    $q->orWhere('email', self::normaliseEmail($email));
                }
            })
            ->get();
    }
}
