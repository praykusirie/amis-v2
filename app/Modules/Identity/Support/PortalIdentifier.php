<?php

namespace App\Modules\Identity\Support;

use App\Models\User;
use App\Modules\Identity\Services\GuardianMatcher;

/** The one place that tells an email from a phone number for portal sign-in and activation. */
final class PortalIdentifier
{
    /** @return array{type: 'email'|'phone', value: string}|null null when it is neither a valid email nor a usable phone number */
    public static function parse(string $raw): ?array
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }
        if (str_contains($raw, '@')) {
            $email = GuardianMatcher::normaliseEmail($raw);

            return filter_var($email, FILTER_VALIDATE_EMAIL) ? ['type' => 'email', 'value' => $email] : null;
        }
        $phone = GuardianMatcher::normalisePhone($raw);

        return preg_match('/^\+\d{8,15}$/', $phone) === 1 ? ['type' => 'phone', 'value' => $phone] : null;
    }

    public static function userFor(string $raw): ?User
    {
        $id = self::parse($raw);

        return match ($id['type'] ?? null) {
            'email' => User::where('email', $id['value'])->first(),
            'phone' => User::where('login_phone', $id['value'])->first(),
            default => null,
        };
    }
}
