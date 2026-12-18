<?php

namespace App\Modules\Legacy\Support;

use App\Modules\Core\Support\DobParser;
use Throwable;

/**
 * Day-first dates. Never new Date(text).
 * [PRIMARY:Migrationdata.js:729-755] accepts "14/12 /2017", "." and "-" separators and 1990..this year.
 * A two-digit year is not guessed: it gets its own code.
 */
class LegacyDob
{
    /** @return array{iso: ?string, code: ?string} */
    public static function parse(?string $raw): array
    {
        $s = trim((string) $raw);
        if ($s === '') {
            return ['iso' => null, 'code' => 'NO_DOB'];
        }
        if (preg_match('/^(\d{4}-\d{1,2}-\d{1,2})(?:[ T].*)?$/', $s, $m)) {
            $s = $m[1];
        } else {
            $s = (string) preg_replace('/\s*[\/.\-]\s*/', '/', $s);
            if (preg_match('/^\d{1,2}\/\d{1,2}\/\d{1,2}$/', $s)) {
                return ['iso' => null, 'code' => 'DOB_TWO_DIGIT_YEAR'];
            }
        }
        try {
            $d = DobParser::parse($s);
        } catch (Throwable) {
            return ['iso' => null, 'code' => 'DOB_INVALID'];
        }
        if ($d->year < 1990 || $d->year > (int) date('Y')) {
            return ['iso' => null, 'code' => 'DOB_OUT_OF_RANGE'];
        }

        return ['iso' => $d->toDateString(), 'code' => null];
    }
}
