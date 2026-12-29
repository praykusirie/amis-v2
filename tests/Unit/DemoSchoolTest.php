<?php

use Database\Seeders\Demo\DemoGuard;
use Database\Seeders\Demo\DemoSchool;

it('describes 350 pupils in 32 classes, one of 40, one of 1 and one empty', function () {
    $classes = DemoSchool::full()->classes;

    expect($classes)->toHaveCount(32)
        ->and(array_sum($classes))->toBe(350)
        ->and($classes['Year 4A'])->toBe(40)
        ->and($classes['Year 9C'])->toBe(1)
        ->and($classes['Year 6C'])->toBe(0);
});

it('keeps every other class between 8 and 14 pupils', function () {
    $others = array_diff_key(DemoSchool::full()->classes, array_flip(['Year 4A', 'Year 9C', 'Year 6C']));

    expect(min($others))->toBeGreaterThanOrEqual(8)->and(max($others))->toBeLessThanOrEqual(14);
});

it('gives each secondary subject a stage, with lower secondary never optional and ICT only there', function () {
    $s = DemoSchool::SUBJECTS;

    expect($s['lower_secondary']['core'])->toHaveCount(14)->toContain('ICT')
        ->and($s['lower_secondary']['optional'])->toBe([])
        ->and($s['igcse']['core'])->toBe(['English', 'Mathematics'])
        ->and($s['igcse']['optional'])->toHaveCount(20)->toContain('Computer Science')->not->toContain('ICT')
        ->and($s['a_level']['core'])->toBe([])
        ->and($s['a_level']['optional'])->toHaveCount(16)->toContain('Computer Science')->not->toContain('ICT');
});

it('places 466 guardian links on 250 guardians, every pupil with one', function () {
    $families = DemoSchool::full()->families();
    $children = array_merge(...array_column($families, 'children'));
    $links = array_sum(array_map(fn (array $f) => count($f['children']) * ($f['second'] ? 2 : 1), $families));
    $guardians = array_sum(array_map(fn (array $f) => $f['second'] ? 2 : 1, $families));

    expect($families)->toHaveCount(190)->and($guardians)->toBe(250)->and($links)->toBe(466)
        ->and($children)->toHaveCount(350)->and(array_unique($children))->toHaveCount(350);
});

it('has a family with three classes and one with two children in one class', function () {
    $school = DemoSchool::full();
    $classOf = $school->classOfPupil();
    $spread = array_map(fn (array $f) => array_map(fn (int $i) => $classOf[$i], $f['children']), $school->families());

    expect(collect($spread)->contains(fn (array $c) => count($c) === 3 && count(array_unique($c)) === 3))->toBeTrue()
        ->and(collect($spread)->contains(fn (array $c) => count($c) === 2 && count(array_unique($c)) === 1))->toBeTrue();
});

it('invents every pupil name with a Demo surname, the same on every run', function () {
    $names = array_map(fn (int $i) => DemoSchool::pupilName($i), range(0, 349));

    expect(collect($names)->every(fn (array $n) => str_starts_with($n[1], 'Demo')))->toBeTrue()
        ->and($names)->toEqual(array_map(fn (int $i) => DemoSchool::pupilName($i), range(0, 349)));
});

it('refuses a real database and the production environment', function (string $environment, string $database) {
    DemoGuard::assertTarget($environment, $database, str_repeat('a', 12));
})->with([
    ['production', 'amis_v2'],
    ['testing', 'amis_v2_real'],
    ['local', 'AMIS_V2_REAL'],
    ['staging', 'cpaneluser_amis_v2_real'],
    ['local', 'amis_legacy'],
    ['staging', 'cpaneluser_amis_legacy'],
])->throws(RuntimeException::class, 'Demo data is refused');

it('refuses a missing or short password', function (?string $password) {
    DemoGuard::assertTarget('local', 'amis_v2', $password);
})->with([null, '', str_repeat('a', 11)])->throws(RuntimeException::class, 'DEMO_USER_PASSWORD');

it('accepts a fake database with a 12 character password', function (string $environment, string $database) {
    DemoGuard::assertTarget($environment, $database, str_repeat('a', 12));
})->with([['local', 'amis_v2'], ['testing', 'amis_v2_test'], ['staging', 'cpaneluser_v2test']])->throwsNoExceptions();

it('never uses Faker or a factory, which the deployed site does not have', function () {
    $files = [...glob(__DIR__.'/../../database/seeders/Demo/*.php'), __DIR__.'/../../database/seeders/DemoDataSeeder.php'];

    expect($files)->not->toBeEmpty();
    foreach ($files as $file) {
        expect(file_get_contents($file))->not->toContain('fake(')->not->toContain('factory(')->not->toContain('Faker');
    }
});
