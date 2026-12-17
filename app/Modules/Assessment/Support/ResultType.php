<?php

namespace App\Modules\Assessment\Support;

/** The result types, and the rounding and window rules a new scheme of each type starts with. */
class ResultType
{
    public const WEIGHTED = 'weighted_components';

    public const MEAN = 'mean_of_available';

    public const RATINGS = 'ratings_only';

    public const ALL = [self::WEIGHTED, self::MEAN, self::RATINGS];

    /**
     * Ordered; every step rounds half away from zero.
     *
     * @return array<int, array{step: string, decimals: int}>
     */
    public static function roundingSteps(string $type): array
    {
        $steps = match ($type) {
            self::WEIGHTED => ['component' => 0, 'group_average' => 0, 'weighted_part' => 0, 'total' => 0],
            self::MEAN => ['component' => 0, 'mean' => 1],
            default => [],
        };

        return array_map(fn ($step, $decimals) => ['step' => $step, 'decimals' => $decimals], array_keys($steps), $steps);
    }

    public static function windowRule(string $type): string
    {
        return $type === self::MEAN ? 'cumulative_assessment' : 'term_open';
    }
}
