<?php

namespace Database\Seeders\Demo;

/**
 * The fake school as plain data: no database, no randomness, so two runs give the same school.
 * The small profile keeps the structure and shrinks the pupils and the Term 1 days (tests only).
 */
final class DemoSchool
{
    private const SIZES = [
        'Nursery' => 10, 'Junior' => 11, 'Senior A' => 12, 'Senior B' => 9,
        'Year 1A' => 12, 'Year 1B' => 10, 'Year 2A' => 11, 'Year 2B' => 9, 'Year 3A' => 12, 'Year 3B' => 10, 'Year 3C' => 8,
        'Year 4A' => 40, 'Year 4B' => 11, 'Year 5A' => 11, 'Year 5B' => 10, 'Year 6A' => 12, 'Year 6B' => 10, 'Year 6C' => 0,
        'Year 7A' => 12, 'Year 7B' => 11, 'Year 8A' => 12, 'Year 8B' => 10, 'Year 8C' => 8, 'Year 9A' => 12, 'Year 9B' => 11, 'Year 9C' => 1,
        'Year 10A' => 12, 'Year 10B' => 11, 'Year 11A' => 12, 'Year 11B' => 10, 'Year 12' => 11, 'Year 13' => 9,
    ];

    /** The structure seeder does not define these; 6C is the deliberately empty class. */
    public const EXTRA_CLASSES = ['Year 6C' => ['Year 6', 'C'], 'Year 8C' => ['Year 8', 'C'], 'Year 9C' => ['Year 9', 'C']];

    public const NO_HOMEROOM = 'Year 8C';

    public const NO_ASSISTANT = 'Year 2B';

    /** Primary subjects come from the reference seeders. */
    public const SUBJECTS = [
        'lower_secondary' => [
            'core' => ['English', 'Mathematics', 'Science', 'ICT', 'History', 'Geography', 'Humanities', 'Swahili', 'French', 'Art', 'Music', 'Sports Science', 'Religious Studies', 'Global Perspective'],
            'optional' => [],
        ],
        'igcse' => [
            'core' => ['English', 'Mathematics'],
            'optional' => ['Extended Mathematics', 'Core Mathematics', 'Biology', 'Chemistry', 'Physics', 'Computer Science', 'History', 'Geography', 'Accounting', 'Business Studies', 'Economics', 'Sociology', 'Art', 'Music', 'Religious Studies', 'Sports Science', 'Swahili', 'French', 'Global Perspective', 'TNT'],
        ],
        'a_level' => [
            'core' => [],
            'optional' => ['English', 'Mathematics', 'Pure Mathematics', 'Statistics', 'Biology', 'Chemistry', 'Physics', 'Computer Science', 'History', 'Geography', 'Accounting', 'Business Studies', 'Economics', 'Sociology', 'Art', 'TNT'],
        ],
    ];

    public const OPTIONS_PER_PUPIL = ['igcse' => 6, 'a_level' => 3];

    private const FIRST_NAMES = ['Amani', 'Baraka', 'Chiku', 'Daudi', 'Eshe', 'Faraji', 'Gasira', 'Hadiya', 'Imani', 'Jabari', 'Kito', 'Lulu', 'Makena', 'Nuru', 'Obasi', 'Pendo', 'Rehani', 'Sanaa', 'Tumaini', 'Upendo', 'Zuri', 'Asha', 'Bahati', 'Dalila', 'Enzi', 'Furaha', 'Goma', 'Haki', 'Issa', 'Jokha'];

    private const SURNAMES = ['Demoson', 'Demowood', 'Demofield', 'Demohill', 'Demovale', 'Demoford', 'Demobrook', 'Demoridge', 'Demolake', 'Demostone', 'Demofern'];

    /** @param  array<string, int>  $classes  display name => pupils */
    private function __construct(public readonly array $classes, public readonly string $term1From) {}

    public static function full(): self
    {
        return new self(self::SIZES, '2026-08-03');
    }

    public static function small(): self
    {
        return new self(array_map(fn (int $n) => match (true) {
            $n === 40 => 4, $n > 1 => 2, default => $n,
        }, self::SIZES), '2026-12-07');
    }

    /** @return array{0: string, 1: string} first and last name of pupil number $i (from 0) */
    public static function pupilName(int $i): array
    {
        if ($i === 3) {
            return ['Alexandrina-Marieclaire Bartholomea', 'Demo-Featheringstonehaugh-Montgomery'];
        }

        // 30 and 11 share no factor, so 330 pupils pass before a full name repeats.
        return [self::FIRST_NAMES[$i % 30], self::SURNAMES[$i % 11]];
    }

    /** @return list<string> class display name of each pupil, in pupil order */
    public function classOfPupil(): array
    {
        $out = [];
        foreach ($this->classes as $name => $n) {
            array_push($out, ...array_fill(0, $n, $name));
        }

        return $out;
    }

    /**
     * Families over all pupils: some with three children far apart (so in different classes and sections),
     * some with two, one pair in the same class, the rest with one; some have a second parent.
     *
     * @return list<array{children: list<int>, second: bool}>
     */
    public function families(): array
    {
        $n = array_sum($this->classes);
        $threes = (int) round($n * 20 / 350);
        $twos = (int) round($n * 120 / 350);
        $left = array_fill_keys(range(0, $n - 1), true);

        $take = function (array $ids) use (&$left): array {
            foreach ($ids as $id) {
                unset($left[$id]);
            }

            return $ids;
        };

        $families = [];
        $third = intdiv($n, 3);
        for ($f = 0; $f < $threes; $f++) {
            $families[] = $take([$f, $f + $third, $f + 2 * $third]);
        }
        // The same-class pair: the last two pupils still free of the largest class.
        $classOf = $this->classOfPupil();
        $largest = array_search(max($this->classes), $this->classes, true);
        $families[] = $take(array_slice(array_values(array_filter(array_keys($left), fn (int $i) => $classOf[$i] === $largest)), -2));

        $rest = array_keys($left);
        $half = intdiv(count($rest), 2);
        for ($i = 0; $i < $twos - 1; $i++) {
            $families[] = $take([$rest[$i], $rest[$i + $half]]);
        }
        foreach (array_keys($left) as $i) {
            $families[] = [$i];
        }

        // Second parents: 8, 40 and 12 of the three, two and one child families at full size.
        $want = [3 => (int) round($threes * 8 / 20), 2 => (int) round($twos * 40 / 120), 1 => (int) round(($n - 3 * $threes - 2 * $twos) * 12 / 50)];

        return array_map(function (array $children) use (&$want): array {
            $size = count($children);
            $second = $want[$size] > 0;
            $want[$size] -= $second ? 1 : 0;

            return ['children' => $children, 'second' => $second];
        }, $families);
    }
}
