<?php

namespace App\Modules\Assessment\Support;

use InvalidArgumentException;

/**
 * Results from plain arrays, no database, so legacy rows can be recalculated too.
 * All arithmetic is on integers (hundredths), halves round up, so float behaviour
 * and the PHP version cannot change a result.
 *
 * A definition: result_type, missing_policy, rounding_steps [{step, decimals}],
 * components [{key, group_key, weight}], bands [{label, min_score, descriptor}].
 */
class ResultCalculator
{
    /** The only missing-score policy each type has a sourced meaning for. */
    public const POLICY = [ResultType::WEIGHTED => 'zero', ResultType::MEAN => 'skip'];

    /**
     * @param  array<string, mixed>  $definition
     * @param  array<string, int|float|string|null>  $values  component key => score, null when not entered
     * @param  list<string>  $absent  component keys marked absent
     * @return array{result_type: string, final: int|float|null, card_value: int|null, grade: string|null, descriptor: string|null, scores: array<string, int|float>, absent: list<string>, groups: array<string, int|float>, parts: array<string, int|float>}
     */
    public function calculate(array $definition, array $values, array $absent = []): array
    {
        $type = $definition['result_type'];
        $steps = $this->steps($definition);

        $keys = array_column($definition['components'], 'key');
        if (array_diff([...array_keys($values), ...$absent], $keys) !== []) {
            throw new InvalidArgumentException('A score belongs to a component this scheme does not have.');
        }
        if ($type === ResultType::WEIGHTED && $absent !== []) {
            throw new InvalidArgumentException('Only a primary scheme has absences.');
        }

        // A group is its own part: sharing a component's key would merge the two.
        if (array_intersect(array_filter(array_column($definition['components'], 'group_key')), $keys) !== []) {
            throw new InvalidArgumentException('A group cannot have the same name as a component.');
        }

        $scores = [];
        foreach ($keys as $key) {
            $value = $values[$key] ?? null;
            if ($value !== null && $value !== '' && ! in_array($key, $absent, true)) {
                $scores[$key] = (int) round((float) $value * 100);
            }
        }

        [$final, $groups, $parts] = $type === ResultType::WEIGHTED
            ? $this->weighted($definition['components'], $scores, $steps)
            : [$this->mean($scores, $steps), [], []];

        $number = fn (?int $h) => $h === null ? null : $this->number($h);

        return [
            'result_type' => $type,
            'final' => $number($final),
            // What a primary card prints: the average rounded again to a whole number.
            'card_value' => $final === null ? null : intdiv($this->round($final, 1, 0), 100),
            ...$this->gradeHundredths($final, 1, $definition['bands']),
            'scores' => array_map($number, $scores),
            'absent' => $absent,
            'groups' => array_map($number, $groups),
            'parts' => array_map($number, $parts),
        ];
    }

    /**
     * Mean of the subject finals that exist, 1 decimal, graded on that value.
     *
     * @param  array<int|string, int|float|null>  $finals
     * @param  list<array<string, mixed>>  $bands
     * @return array{final: int|float|null, grade: string|null, descriptor: string|null}
     */
    public function secondaryOverall(array $finals, array $bands): array
    {
        [$sum, $count] = $this->sum($finals);
        $overall = $count === 0 ? null : $this->round($sum, $count, 1);

        return ['final' => $overall === null ? null : $this->number($overall), ...$this->gradeHundredths($overall, 1, $bands)];
    }

    /**
     * Mean of the 1-decimal subject averages, shown to 2 decimals, graded on the unrounded mean.
     *
     * @param  array<int|string, int|float|null>  $averages
     * @param  list<array<string, mixed>>  $bands
     * @return array{final: int|float|null, grade: string|null, descriptor: string|null}
     */
    public function primaryOverall(array $averages, array $bands): array
    {
        [$sum, $count] = $this->sum($averages);

        return [
            'final' => $count === 0 ? null : $this->number($this->round($sum, $count, 2)),
            ...$this->gradeHundredths($count === 0 ? null : $sum, max($count, 1), $bands),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $bands
     * @return array{grade: string|null, descriptor: string|null}
     */
    public function grade(int|float|null $value, array $bands): array
    {
        return $this->gradeHundredths($value === null ? null : (int) round($value * 100), 1, $bands);
    }

    /**
     * The highest band that starts at or below num/den (in hundredths).
     *
     * @param  list<array<string, mixed>>  $bands
     * @return array{grade: string|null, descriptor: string|null}
     */
    private function gradeHundredths(?int $num, int $den, array $bands): array
    {
        $best = null;
        foreach ($num === null ? [] : $bands as $band) {
            $min = (int) round((float) $band['min_score'] * 100);
            if ($num >= $min * $den && ($best === null || $min > $best[0])) {
                $best = [$min, $band];
            }
        }

        return ['grade' => $best[1]['label'] ?? null, 'descriptor' => $best[1]['descriptor'] ?? null];
    }

    /**
     * @param  list<array<string, mixed>>  $components
     * @param  array<string, int>  $scores
     * @param  array<string, int>  $steps
     * @return array{int|null, array<string, int>, array<string, int>}
     */
    private function weighted(array $components, array $scores, array $steps): array
    {
        $parts = [];
        foreach ($components as $c) {
            $name = $c['group_key'] ?? null;
            $part = $name ?? $c['key'];
            $parts[$part] ??= ['weight' => (int) round((float) $c['weight'] * 100), 'group' => $name !== null, 'scores' => []];
            if (isset($scores[$c['key']])) {
                // As v1: only grouped scores are rounded before they are used.
                $parts[$part]['scores'][] = $name === null ? $scores[$c['key']] : $this->round($scores[$c['key']], 1, $steps['component']);
            }
        }

        $groups = [];
        $weighted = [];
        foreach ($parts as $name => $part) {
            $count = count($part['scores']);
            $value = 0;
            if ($count > 0) {
                $value = $part['group'] ? $this->round(array_sum($part['scores']), $count, $steps['group_average']) : $part['scores'][0];
                if ($part['group']) {
                    $groups[$name] = $value;
                }
            }
            $weighted[$name] = $this->round($value * $part['weight'], 10000, $steps['weighted_part']);
        }

        return [$scores === [] ? null : $this->round(array_sum($weighted), 1, $steps['total']), $groups, $weighted];
    }

    /**
     * @param  array<string, int>  $scores
     * @param  array<string, int>  $steps
     */
    private function mean(array $scores, array $steps): ?int
    {
        if ($scores === []) {
            return null;
        }
        $rounded = array_map(fn (int $score) => $this->round($score, 1, $steps['component']), $scores);

        return $this->round(array_sum($rounded), count($rounded), $steps['mean']);
    }

    /**
     * @param  array<int|string, int|float|null>  $values
     * @return array{int, int} sum in hundredths, how many
     */
    private function sum(array $values): array
    {
        $present = array_filter($values, fn ($v) => $v !== null);

        return [array_sum(array_map(fn ($v) => (int) round($v * 100), $present)), count($present)];
    }

    /** Rounds num/den (in hundredths, never negative) half-up to $decimals; the answer is in hundredths. */
    private function round(int $num, int $den, int $decimals): int
    {
        $unit = 10 ** (2 - $decimals);

        return intdiv(2 * $num + $den * $unit, 2 * $den * $unit) * $unit;
    }

    private function number(int $hundredths): int|float
    {
        return $hundredths % 100 === 0 ? intdiv($hundredths, 100) : $hundredths / 100;
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array<string, int> step => decimals
     */
    private function steps(array $definition): array
    {
        $type = $definition['result_type'];
        if (! isset(self::POLICY[$type]) || ($definition['missing_policy'] ?? null) !== self::POLICY[$type]) {
            throw new InvalidArgumentException('This scheme cannot be calculated: check its result type and missing-score setting.');
        }

        $steps = array_column($definition['rounding_steps'], 'decimals', 'step');
        $expected = array_column(ResultType::roundingSteps($type), 'step');
        if (array_diff($expected, array_keys($steps)) !== [] || array_diff(array_keys($steps), $expected) !== []
            || array_filter($steps, fn ($d) => ! in_array($d, [0, 1, 2], true)) !== []) {
            throw new InvalidArgumentException('This scheme has rounding steps the calculator does not know.');
        }

        return $steps;
    }
}
