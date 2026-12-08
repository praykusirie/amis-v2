<?php

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Models\Guardian;
use Illuminate\Support\Collection;

class GuardianMatcher
{
    /**
     * Normalise a phone number to Tanzania +255 format.
     * A 10-digit number starting with 0 is treated as a Tanzanian local number.
     * All other numbers are returned unchanged.
     */
    public static function normalisePhone(string $raw): string
    {
        $raw = trim($raw);

        if (preg_match('/^0(\d{9})$/', $raw, $m)) {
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
