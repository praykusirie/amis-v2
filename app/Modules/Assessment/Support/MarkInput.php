<?php

namespace App\Modules\Assessment\Support;

use InvalidArgumentException;

/** A typed mark: checked as typed (never clamped), then rounded to a whole number. Blank is "not entered". */
class MarkInput
{
    /** The highest mark a cell takes. The grids show it in the column hint, so server and hint cannot disagree. */
    public const MAX = 100;

    public static function parse(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (! is_numeric($value) || ! is_finite((float) $value) || $value < 0 || $value > self::MAX) {
            throw new InvalidArgumentException('Marks must be numbers between 0 and 100, or blank.');
        }

        return (int) round((float) $value);
    }
}
