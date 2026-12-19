<?php

namespace App\Modules\Legacy\Support;

/** [13c R7, R8] Parses one mark explicitly. A value that is not a clean number from 0 to 100 is only ever reported by its shape. */
final class MarkValue
{
    /** @return array{0: 'blank'}|array{0: 'ok', 1: string}|array{0: 'bad', 1: string} */
    public static function parse(mixed $raw): array
    {
        if ($raw === null) {
            return ['blank'];
        }
        $v = trim((string) $raw);
        if ($v === '') {
            return ['blank'];
        }
        if (preg_match('/^\d{1,3}(\.\d{1,2})?$/', $v) === 1) {
            return (float) $v <= 100 ? ['ok', $v] : ['bad', 'VALUE_OVER_100'];
        }
        if (preg_match('/^-\d+(\.\d+)?$/', $v) === 1) {
            return ['bad', 'VALUE_NEGATIVE'];
        }
        if (preg_match('/^\d+\.\d{3,}$/', $v) === 1) {
            return ['bad', 'VALUE_DECIMALS'];
        }
        if (preg_match('/^\d{4,}(\.\d+)?$/', $v) === 1) {
            return ['bad', 'VALUE_OVER_100'];
        }

        return ['bad', 'VALUE_TEXT'];
    }

    /** Two stored or typed values are the same mark when they agree to the hundredth. */
    public static function same(string|float|int|null $a, string|float|int|null $b): bool
    {
        return $a !== null && $b !== null && (int) round((float) $a * 100) === (int) round((float) $b * 100);
    }
}
