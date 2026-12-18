<?php

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Models\Guardian;
use Illuminate\Support\Collection;

class GuardianMatcher
{
    /**
     * Normalise a phone number to Tanzania +255 format.
     * Spaces, dashes, dots and brackets are ignored. A leading 0, 255, +255 or 00255
     * followed by 9 digits becomes +255 and those 9 digits. Anything else is returned trimmed, unchanged.
     */
    public static function normalisePhone(string $raw): string
    {
        $raw = trim($raw);

        if (preg_match('/^(?:\+255|00255|255|0)(\d{9})$/', preg_replace('/[\s\-.()\[\]]/', '', $raw), $m)) {
            return '+255'.$m[1];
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
