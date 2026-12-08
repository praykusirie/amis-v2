<?php

namespace App\Modules\Core\Support;

use Carbon\Carbon;
use InvalidArgumentException;

class DobParser
{
    /**
     * Parse a day-first date string "DD/MM/YYYY" into a Carbon instance.
     *
     * Never uses Carbon::parse() on raw text because it misreads day-first formats.
     *
     * @throws InvalidArgumentException if the string is not in d/m/Y format or the date is invalid
     */
    public static function parse(string $value): Carbon
    {
        $dt = \DateTime::createFromFormat('!d/m/Y', $value);

        if ($dt === false) {
            throw new InvalidArgumentException("Cannot parse date: '{$value}'. Expected DD/MM/YYYY.");
        }

        // createFromFormat can return a rolled-forward date for impossible days (e.g. 31/02).
        // getLastErrors() reports these as warnings even when it returns a date object.
        $errors = \DateTime::getLastErrors();
        if ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) {
            throw new InvalidArgumentException("Invalid date: '{$value}'.");
        }

        return Carbon::instance($dt);
    }
}
