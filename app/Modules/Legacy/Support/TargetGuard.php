<?php

namespace App\Modules\Legacy\Support;

use Illuminate\Support\Facades\DB;

/** Decides whether an import may touch the connected database. Separate from the applier on purpose. */
class TargetGuard
{
    /** Databases that hold fake data for the agents, or the read-only v1 copy. */
    public const DENIED = ['amis_v2', 'amis_v2_test', 'amis_legacy'];

    /** @return list<string> a test may override the list in-process; nothing in .env can */
    public static function denied(): array
    {
        return config('legacy.denied_targets', self::DENIED);
    }

    public static function connectedDatabase(): string
    {
        return (string) DB::selectOne('select database() as d')->d;
    }

    /** @throws LegacyRefused */
    public static function check(?string $confirm, ?string $actual = null): string
    {
        $actual ??= self::connectedDatabase();
        $legacy = (string) config('database.connections.legacy.database');
        // Same database and no table prefix would mean the importer reads the very tables it writes.
        $sameAsLegacy = $legacy !== '' && strcasecmp($actual, $legacy) === 0 && (string) config('database.connections.legacy.prefix', '') === '';

        if ($confirm === null || $confirm === '') {
            throw new LegacyRefused('CONFIRM_TARGET_MISSING');
        }
        if ($confirm !== $actual) {
            throw new LegacyRefused('CONFIRM_TARGET_MISMATCH');
        }
        if (in_array(strtolower($actual), self::denied(), true) || $sameAsLegacy) {
            throw new LegacyRefused('TARGET_NOT_ALLOWED');
        }

        return $actual;
    }
}
