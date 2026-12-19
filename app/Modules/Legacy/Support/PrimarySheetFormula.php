<?php

namespace App\Modules\Legacy\Support;

/**
 * [13c R22] An independent copy of the primary Apps Script arithmetic ([PRIMARY:01_Core.js averageScores_, scoreToGrade_, 05_Results.js
 * getNumericResultsSummary_, reportcards.js Math.round on the card]). It uses the same double arithmetic as JavaScript, so it differs
 * from v2's exact half-up integers only where the script's floating point does. Never used to write anything.
 */
final class PrimarySheetFormula
{
    private const BOUNDARIES = [[90, 'A*'], [80, 'A'], [70, 'B'], [60, 'C'], [50, 'D'], [40, 'E'], [0, 'U']];

    /** JavaScript parseFloat on a cell: the leading number, or null. */
    public static function parseFloat(mixed $v): ?float
    {
        return preg_match('/^\s*([+-]?(?:\d+\.?\d*|\.\d+)(?:[eE][+-]?\d+)?)/', (string) $v, $m) === 1 ? (float) $m[1] : null;
    }

    /** Math.round(x): halves go up. */
    public static function jsRound(float $x): int
    {
        return (int) floor($x + 0.5);
    }

    /**
     * averageScores_: mean of the numbers that are 0 or more, one decimal; null when there are none.
     *
     * @param  list<mixed>  $scores
     */
    public static function average(array $scores): ?float
    {
        $valid = [];
        foreach ($scores as $s) {
            $n = self::parseFloat($s);
            if ($n !== null && $n >= 0) {
                $valid[] = $n;
            }
        }
        if ($valid === []) {
            return null;
        }

        return self::jsRound(array_sum($valid) / count($valid) * 10) / 10;
    }

    /** scoreToGrade_: clamps 0 to 100, first boundary the score reaches. */
    public static function grade(float $score): string
    {
        $n = max(0.0, min(100.0, $score));
        foreach (self::BOUNDARIES as [$min, $grade]) {
            if ($n >= $min) {
                return $grade;
            }
        }

        return 'U';
    }

    /**
     * Number.prototype.toFixed(2): the exact decimal value of the double, halves going up. PHP prints the exact expansion of a double
     * (at most 50 digits after the point for these sizes), so the third digit decides.
     */
    public static function toFixed2(float $x): string
    {
        $exact = sprintf('%.50f', abs($x));
        [$int, $frac] = explode('.', $exact);
        $cents = (int) $int * 100 + (int) substr($frac, 0, 2) + ((int) $frac[2] >= 5 ? 1 : 0);

        return ($x < 0 ? '-' : '').intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    /**
     * The overall of a student: mean of the subject averages, printed with two decimals.
     *
     * @param  list<float>  $averages
     */
    public static function overall(array $averages): ?string
    {
        return $averages === [] ? null : self::toFixed2(array_sum($averages) / count($averages));
    }
}
