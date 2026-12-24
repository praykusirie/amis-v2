<?php

namespace App\Modules\Legacy\Support;

/**
 * [4a2, owner-accepted] Does a v1 comment rule's score range equal a v2 grade band? A v2 band stores only its lower bound
 * and runs up to the next band, so the v1 range matches when its minimum is the band minimum and its maximum lies in
 * [next band minimum - 1, next band minimum). The top band has no next band: its maximum must be 100.
 * Works in hundredths so 89.99 and 90 never meet through float rounding.
 */
final class BandRange
{
    private const TOP = 10000;

    private const STEP = 100;

    public static function cents(string|int|float $score): int
    {
        return (int) round(((float) $score) * 100);
    }

    /** @param  string|int|float|null  $nextBandMin  null for the top band */
    public static function matches(string|int|float $v1Min, string|int|float $v1Max, string|int|float $bandMin, string|int|float|null $nextBandMin): bool
    {
        if (self::cents($v1Min) !== self::cents($bandMin)) {
            return false;
        }
        $max = self::cents($v1Max);
        if ($nextBandMin === null) {
            return $max === self::TOP;
        }
        $next = self::cents($nextBandMin);

        return $max >= $next - self::STEP && $max < $next;
    }
}
