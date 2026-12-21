<?php

namespace App\Modules\Reporting\Support;

/**
 * Spreadsheet formula injection: a text cell that starts with = + - @ tab or CR is prefixed with an apostrophe so Excel
 * shows it as text. Numbers are written as typed numbers and stay untouched (a mark of -5 is a number, not a formula).
 */
final class Sanitizer
{
    public static function cell(mixed $value): int|float|string
    {
        if ($value === null) {
            return '';
        }
        if (is_int($value) || is_float($value)) {
            return $value;
        }
        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }
        $text = (string) $value;

        return preg_match('/^[=+\-@\t\r]/', $text) === 1 ? "'".$text : $text;
    }
}
