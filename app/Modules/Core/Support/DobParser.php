<?php

namespace App\Modules\Core\Support;

use Carbon\Carbon;
use InvalidArgumentException;

class DobParser
{
    // Excel serial date range: ~1927-01-01 (10000) to ~2064-05-23 (60000)
    private const EXCEL_SERIAL_MIN = 10000;

    private const EXCEL_SERIAL_MAX = 60000;

    /**
     * Parse a date value into a Carbon instance.
     *
     * Accepts:
     *  - DD/MM/YYYY or D/M/YYYY  (day-first, the AMIS Primary convention)
     *  - YYYY-MM-DD              (ISO, produced by FileParser for XLSX date cells)
     *  - Excel serial integer    (integer string in range 10000–60000)
     *
     * Never uses Carbon::parse() on free text — it misreads day-first formats.
     *
     * @throws InvalidArgumentException if the value cannot be parsed or the date is invalid
     */
    public static function parse(string $value): Carbon
    {
        $value = trim($value);

        // Excel serial: a pure-integer string in a sane range
        if (ctype_digit($value)) {
            $serial = (int) $value;
            if ($serial < self::EXCEL_SERIAL_MIN || $serial > self::EXCEL_SERIAL_MAX) {
                throw new InvalidArgumentException(
                    "Cannot parse date: '{$value}'. Expected DD/MM/YYYY, YYYY-MM-DD, or a valid Excel date serial."
                );
            }

            // Excel epoch is 1899-12-30 (accounting for the Lotus 1-2-3 leap-year bug)
            $dt = \DateTime::createFromFormat('!U', (string) (($serial - 25569) * 86400));
            if ($dt === false) {
                throw new InvalidArgumentException("Cannot parse Excel serial date: '{$value}'.");
            }

            return Carbon::instance($dt);
        }

        // ISO YYYY-MM-DD
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            $dt = \DateTime::createFromFormat('!Y-m-d', $value);
            if ($dt === false) {
                throw new InvalidArgumentException("Invalid ISO date: '{$value}'.");
            }
            $errors = \DateTime::getLastErrors();
            if ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) {
                throw new InvalidArgumentException("Invalid date: '{$value}'.");
            }

            return Carbon::instance($dt);
        }

        // Day-first D/M/YYYY or DD/MM/YYYY
        // j/n/Y accepts both zero-padded and non-padded day/month
        $dt = \DateTime::createFromFormat('!j/n/Y', $value);
        if ($dt === false) {
            throw new InvalidArgumentException(
                "Cannot parse date: '{$value}'. Expected DD/MM/YYYY, YYYY-MM-DD, or a valid Excel date serial."
            );
        }

        $errors = \DateTime::getLastErrors();
        if ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) {
            throw new InvalidArgumentException("Invalid date: '{$value}'.");
        }

        return Carbon::instance($dt);
    }
}
