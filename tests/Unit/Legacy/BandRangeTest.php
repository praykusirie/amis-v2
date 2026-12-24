<?php

use App\Modules\Legacy\Support\BandRange;

// Band B starts at 80, the next band (A) at 90; the top band A runs to 100; the bottom band U starts at 0 with E at 40 above it.
it('matches a v1 range against a band', function (string $min, string $max, string $bandMin, ?string $next, bool $expected) {
    expect(BandRange::matches($min, $max, $bandMin, $next))->toBe($expected);
})->with([
    '80-89' => ['80', '89', '80', '90', true],
    '80-89.99' => ['80.00', '89.99', '80', '90', true],
    '80-90 reaches the next band' => ['80', '90', '80', '90', false],
    '80-88 leaves a gap' => ['80', '88', '80', '90', false],
    '79-89 wrong minimum' => ['79', '89', '80', '90', false],
    'top band 90-100' => ['90', '100', '90', null, true],
    'top band 90-100.00' => ['90.00', '100.00', '90', null, true],
    'top band 85-100 wrong minimum' => ['85', '100', '90', null, false],
    'top band 90-99 stops short' => ['90', '99', '90', null, false],
    'top band 90-101 overshoots' => ['90', '101', '90', null, false],
    'bottom band U 0-39' => ['0', '39', '0', '40', true],
    'bottom band U 0-39.99' => ['0', '39.99', '0', '40', true],
    'bottom band U 0-40' => ['0', '40', '0', '40', false],
    'bottom band U 0-38' => ['0', '38', '0', '40', false],
]);

it('compares in hundredths so a float cannot blur 89.99 and 90', function () {
    expect(BandRange::cents('89.99'))->toBe(8999)->and(BandRange::cents('90'))->toBe(9000)->and(BandRange::cents('0.29'))->toBe(29);
});
