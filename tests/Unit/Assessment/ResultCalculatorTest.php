<?php

namespace Tests\Unit\Assessment;

use App\Modules\Assessment\Support\MarkInput;
use App\Modules\Assessment\Support\ResultCalculator;
use App\Modules\Assessment\Support\ResultType;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Golden fixtures. Expected values are hand-computed from v1 includes/grading_engine.php
 * (computeWeightedGrade, amisFinalAverage) and primary 01_Core.js (averageScores_).
 */
class ResultCalculatorTest extends TestCase
{
    private const LS = ['A' => 81, 'B' => 66, 'C' => 51, 'D' => 36, 'E' => 21, 'F' => 0];

    private const CAMBRIDGE = ['A*' => 90, 'A' => 80, 'B' => 70, 'C' => 60, 'D' => 50, 'E' => 40, 'F' => 30, 'G' => 20, 'U' => 0];

    private const PRIMARY = ['A*' => 90, 'A' => 80, 'B' => 70, 'C' => 60, 'D' => 50, 'E' => 40, 'U' => 0];

    /**
     * @param  array<string, int>  $mins
     * @return list<array{label: string, min_score: int, descriptor: ?string}>
     */
    private static function bands(array $mins): array
    {
        return array_map(fn ($label, $min) => ['label' => $label, 'min_score' => $min, 'descriptor' => null], array_keys($mins), $mins);
    }

    /**
     * @param  array<string, int>  $scale
     * @return array<string, mixed>
     */
    private static function weighted(array $scale, int $cw = 25, int $mid = 25, int $end = 50): array
    {
        $row = fn (string $key, int $weight, ?string $group = null) => ['key' => $key, 'group_key' => $group, 'weight' => $weight];

        return [
            'result_type' => ResultType::WEIGHTED,
            'missing_policy' => 'zero',
            'rounding_steps' => ResultType::roundingSteps(ResultType::WEIGHTED),
            'components' => [
                $row('cl1', $cw, 'classwork'), $row('cl2', $cw, 'classwork'), $row('cl3', $cw, 'classwork'),
                $row('midterm', $mid), $row('endterm', $end),
            ],
            'bands' => self::bands($scale),
        ];
    }

    /** @return array<string, mixed> */
    private static function mean(): array
    {
        return [
            'result_type' => ResultType::MEAN,
            'missing_policy' => 'skip',
            'rounding_steps' => ResultType::roundingSteps(ResultType::MEAN),
            'components' => array_map(fn ($key) => ['key' => $key, 'group_key' => null, 'weight' => null], ['monthly', 'midterm', 'endterm']),
            'bands' => self::bands(self::PRIMARY),
        ];
    }

    /** @return iterable<string, array{list<int|null>, ?int, ?string, ?string}> cl1, cl2, cl3, mid, end */
    public static function secondary(): iterable
    {
        // F = round(round(avg cl) x 0.25) + round(mid x 0.25) + round(end x 0.50)
        yield 'S1 all five: 20+15+40' => [[70, 80, 90, 60, 80], 75, 'B', 'B'];
        yield 'S2 cl 75.5->76: 19+15+40' => [[70, 81, null, 60, 80], 74, 'B', 'B'];
        yield 'S3 no midterm: 20+0+40' => [[70, 80, 90, null, 80], 60, 'C', 'C'];
        yield 'S4 only endterm: 0+0+40' => [[null, null, null, null, 80], 40, 'D', 'E'];
        yield 'S5 real zeros' => [[0, 0, 0, 0, 0], 0, 'F', 'U'];
        yield 'S6 0+13(12.5)+25' => [[0, null, null, 50, 50], 38, 'D', 'F'];
        yield 'S7 82.5->83: 21+19+38' => [[82, 83, null, 74, 75], 78, 'B', 'B'];
        yield 'S8 74.5->75: 19+15+30' => [[74, 75, null, 60, 60], 64, 'C', 'C'];
        yield 'S9 20+20+41(40.5)' => [[81, 81, 81, 81, 81], 81, 'A', 'A'];
        yield 'S10 20+20+40' => [[80, 80, 80, 80, 80], 80, 'B', 'A'];
        yield 'S11 22+22+45' => [[88, 88, 88, 88, 90], 89, 'A', 'A'];
        yield 'S12 22+23+45' => [[88, 88, 88, 92, 90], 90, 'A', 'A*'];
        yield 'S13 0+17(16.5)+33(32.5)' => [[null, null, null, 66, 65], 50, 'D', 'D'];
        yield 'S14 only cl1: 25' => [[100, null, null, null, null], 25, 'E', 'G'];
        yield 'S15 nothing entered' => [[null, null, null, null, null], null, null, null];
    }

    /** @param  list<int|null>  $marks */
    #[DataProvider('secondary')]
    public function test_secondary_finals_match_v1(array $marks, ?int $final, ?string $lower, ?string $cambridge): void
    {
        $values = array_combine(['cl1', 'cl2', 'cl3', 'midterm', 'endterm'], $marks);
        foreach ([[self::LS, $lower], [self::CAMBRIDGE, $cambridge]] as [$scale, $grade]) {
            $result = (new ResultCalculator)->calculate(self::weighted($scale), $values);
            $this->assertSame($final, $result['final']);
            $this->assertSame($grade, $result['grade']);
        }
    }

    public function test_every_rounding_step_is_kept(): void
    {
        $result = (new ResultCalculator)->calculate(self::weighted(self::LS), ['cl1' => 82, 'cl2' => 83, 'midterm' => 74, 'endterm' => 75]);

        $this->assertSame(['classwork' => 83], $result['groups']);
        $this->assertSame(['classwork' => 21, 'midterm' => 19, 'endterm' => 38], $result['parts']);
    }

    public function test_edited_weights_are_honoured(): void
    {
        // 80x0.20=16, 60x0.30=18, 80x0.50=40
        $result = (new ResultCalculator)->calculate(self::weighted(self::LS, 20, 30, 50), ['cl1' => 70, 'cl2' => 80, 'cl3' => 90, 'midterm' => 60, 'endterm' => 80]);

        $this->assertSame(74, $result['final']);
    }

    public function test_legacy_decimals_are_treated_as_v1_treats_them(): void
    {
        // v1 rounds classwork scores but not midterm before weighting: 65.9 x 0.25 = 16.475 -> 16, not 66 x 0.25 -> 17.
        $result = (new ResultCalculator)->calculate(self::weighted(self::LS), ['midterm' => '65.90']);
        $this->assertSame(16, $result['final']);

        // Classwork 74.5 -> 75, 75.4 -> 75: avg 75, x0.25 = 18.75 -> 19.
        $result = (new ResultCalculator)->calculate(self::weighted(self::LS), ['cl1' => '74.50', 'cl2' => '75.40']);
        $this->assertSame(19, $result['final']);
    }

    public function test_each_classwork_mark_is_rounded_before_the_average(): void
    {
        // As v1: 73, 73, 74 -> 73.33 -> 73 -> x25% = 18.25 -> 18. Unrounded marks give 74 and 19.
        $marks = ['cl1' => 73.4, 'cl2' => 73.4, 'cl3' => 74.4];

        $this->assertSame(18, (new ResultCalculator)->calculate(self::weighted(self::LS), $marks)['final']);
    }

    public function test_a_score_left_on_an_absent_component_is_not_counted(): void
    {
        // Monthly 60 and Endterm 70 -> 65. Counting the 90 would give 73.3.
        $result = (new ResultCalculator)->calculate(self::mean(), ['monthly' => 60, 'midterm' => 90, 'endterm' => 70], ['midterm']);

        $this->assertSame(65, $result['final']);
    }

    public function test_a_group_named_like_a_component_is_refused(): void
    {
        // Merged into one part, 100 and 100 would give 50.
        $definition = self::weighted(self::LS);
        $definition['components'] = [['key' => 'cl1', 'group_key' => 'endterm', 'weight' => 50], ['key' => 'endterm', 'group_key' => null, 'weight' => 50]];

        $this->expectException(InvalidArgumentException::class);
        (new ResultCalculator)->calculate($definition, ['cl1' => 100, 'endterm' => 100]);
    }

    public function test_band_edges(): void
    {
        $grade = fn (array $scale, float $value) => (new ResultCalculator)->grade($value, self::bands($scale))['grade'];

        $this->assertSame('B', $grade(self::LS, 80.99));
        $this->assertSame('A', $grade(self::LS, 81));
        $this->assertSame('A', $grade(self::CAMBRIDGE, 89.99));
        $this->assertSame('A*', $grade(self::CAMBRIDGE, 90));
    }

    /** @return iterable<string, array{array<string, int|null>, list<string>, int|float|null, ?int, ?string}> */
    public static function primary(): iterable
    {
        yield 'P1 one score' => [['monthly' => 67], [], 67, 67, 'C'];
        yield 'P2 two scores' => [['monthly' => 70, 'midterm' => 75], [], 72.5, 73, 'B'];
        yield 'P3 three scores' => [['monthly' => 80, 'midterm' => 85, 'endterm' => 90], [], 85, 85, 'A'];
        yield 'P4 211/3 = 70.33' => [['monthly' => 70, 'midterm' => 70, 'endterm' => 71], [], 70.3, 70, 'B'];
        yield 'P5 89.5 prints 90 with grade A' => [['monthly' => 89, 'midterm' => 90], [], 89.5, 90, 'A'];
        yield 'P6 269/3 = 89.67' => [['monthly' => 89, 'midterm' => 90, 'endterm' => 90], [], 89.7, 90, 'A'];
        yield 'P7 absent left out' => [['monthly' => 60, 'endterm' => 70], ['midterm'], 65, 65, 'C'];
        yield 'P8 zero is a score' => [['monthly' => 0], [], 0, 0, 'U'];
        yield 'only absent' => [[], ['monthly'], null, null, null];
    }

    /**
     * @param  array<string, int|null>  $values
     * @param  list<string>  $absent
     */
    #[DataProvider('primary')]
    public function test_primary_averages_match_the_apps_script(array $values, array $absent, int|float|null $final, ?int $card, ?string $grade): void
    {
        $result = (new ResultCalculator)->calculate(self::mean(), $values, $absent);

        $this->assertSame($final, $result['final']);
        $this->assertSame($card, $result['card_value']);
        $this->assertSame($grade, $result['grade']);
    }

    public function test_secondary_overall_is_the_mean_of_whole_finals_to_one_decimal(): void
    {
        $calculator = new ResultCalculator;

        // (78 + 75) / 2 = 76.5; a subject with no result is skipped.
        $this->assertSame(['final' => 76.5, 'grade' => 'B', 'descriptor' => null], $calculator->secondaryOverall([78, 75, null], self::bands(self::LS)));
        // (81 + 80 + 80) / 3 = 80.33 -> 80.3, graded on 80.3.
        $this->assertSame(80.3, $calculator->secondaryOverall([81, 80, 80], self::bands(self::LS))['final']);
        $this->assertNull($calculator->secondaryOverall([null], self::bands(self::LS))['final']);
    }

    public function test_primary_overall_is_two_decimals_and_graded_unrounded(): void
    {
        $overall = fn (array $averages) => (new ResultCalculator)->primaryOverall($averages, self::bands(self::PRIMARY));

        // P11: 227.5 / 3 = 75.833
        $this->assertSame(75.83, $overall([70, 72.5, 85])['final']);
        // P9: 420 / 7 = 60
        $this->assertSame(60, $overall([90, 80, 70, 60, 50, 40, 30])['final']);
        // P10: 281 / 4 = 70.25
        $this->assertSame(70.25, $overall([70, 70, 70, 71])['final']);
        // Recorded difference: 160.1 / 4 = 40.025. Half-up gives 40.03; the old page's toFixed(2) showed 40.02.
        $this->assertSame(40.03, $overall([40, 40, 40, 40.1])['final']);
        // 89.9 x 6 + 90.5 = 629.9, / 7 = 89.9857: shows 89.99 and stays grade A.
        $this->assertSame(['final' => 89.99, 'grade' => 'A', 'descriptor' => null], $overall([89.9, 89.9, 89.9, 89.9, 89.9, 89.9, 90.5]));
    }

    public function test_the_rounding_decimals_come_from_the_scheme(): void
    {
        $definition = self::mean();
        $definition['rounding_steps'][1]['decimals'] = 0;

        $this->assertSame(73, (new ResultCalculator)->calculate($definition, ['monthly' => 70, 'midterm' => 75])['final']);
    }

    public function test_schemes_the_calculator_does_not_understand_are_refused(): void
    {
        $unknownStep = self::mean();
        $unknownStep['rounding_steps'][] = ['step' => 'median', 'decimals' => 0];
        $missingStep = self::mean();
        array_pop($missingStep['rounding_steps']);
        $skipping = ['missing_policy' => 'skip'] + self::weighted(self::LS);
        $zeroing = ['missing_policy' => 'zero'] + self::mean();
        $ratings = ['result_type' => ResultType::RATINGS] + self::mean();

        foreach ([$unknownStep, $missingStep, $skipping, $zeroing, $ratings] as $definition) {
            try {
                (new ResultCalculator)->calculate($definition, []);
                $this->fail('accepted');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_absent_and_unknown_components_are_refused(): void
    {
        foreach ([[self::weighted(self::LS), [], ['midterm']], [self::mean(), ['cl1' => 50], []], [self::mean(), [], ['cl1']]] as [$definition, $values, $absent]) {
            try {
                (new ResultCalculator)->calculate($definition, $values, $absent);
                $this->fail('accepted');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_marks_are_validated_before_rounding(): void
    {
        foreach ([[null, null], ['', null], [0, 0], ['0', 0], [99.5, 100], ['74.4', 74], [100, 100]] as [$in, $out]) {
            $this->assertSame($out, MarkInput::parse($in));
        }
        foreach (['abc', 100.4, 101, -1, -0.4, true, [], INF, NAN, '  '] as $bad) {
            try {
                MarkInput::parse($bad);
                $this->fail('accepted '.var_export($bad, true));
            } catch (InvalidArgumentException $e) {
                $this->assertStringContainsString('between 0 and 100', $e->getMessage());
            }
        }
    }
}
