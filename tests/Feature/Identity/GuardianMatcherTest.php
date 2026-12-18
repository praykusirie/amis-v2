<?php

namespace Tests\Feature\Identity;

use App\Modules\Identity\Models\Guardian;
use App\Modules\Identity\Services\GuardianMatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// ── normalisePhone ────────────────────────────────────────────────────────────

test('normalises 0712 local to +255712', function () {
    expect(GuardianMatcher::normalisePhone('0712345678'))->toBe('+255712345678');
});

test('leaves +255 international phone unchanged', function () {
    expect(GuardianMatcher::normalisePhone('+255712345678'))->toBe('+255712345678');
});

test('leaves non-Tanzania phone unchanged', function () {
    expect(GuardianMatcher::normalisePhone('+447911123456'))->toBe('+447911123456');
});

// ── normaliseEmail ────────────────────────────────────────────────────────────

test('lowercases and trims email', function () {
    expect(GuardianMatcher::normaliseEmail('  ALICE@EXAMPLE.COM  '))->toBe('alice@example.com');
});

// ── findMatches ───────────────────────────────────────────────────────────────

test('findMatches returns guardian with matching phone_e164', function () {
    Guardian::factory()->create(['phone' => '0712345678', 'phone_e164' => '+255712345678']);

    $matches = GuardianMatcher::findMatches(phone: '0712345678');

    expect($matches)->toHaveCount(1);
});

test('findMatches returns guardian with matching email', function () {
    Guardian::factory()->create(['email' => 'alice@example.com']);

    $matches = GuardianMatcher::findMatches(email: 'ALICE@EXAMPLE.COM');

    expect($matches)->toHaveCount(1);
});

test('findMatches returns empty when no match', function () {
    Guardian::factory()->create(['phone' => '0799999999', 'phone_e164' => '+255799999999']);

    $matches = GuardianMatcher::findMatches(phone: '0788000000');

    expect($matches)->toBeEmpty();
});

test('findMatches matches by phone OR email', function () {
    $g1 = Guardian::factory()->create(['phone' => '0712345678', 'phone_e164' => '+255712345678', 'email' => 'other@example.com']);
    $g2 = Guardian::factory()->create(['phone' => '0799000000', 'phone_e164' => '+255799000000', 'email' => 'alice@example.com']);

    $matches = GuardianMatcher::findMatches(phone: '0712345678', email: 'alice@example.com');

    expect($matches->pluck('id')->sort()->values())
        ->toMatchArray(collect([$g1->id, $g2->id])->sort()->values()->all());
});

test('writes of one number all give the same canonical form', function (string $written) {
    expect(GuardianMatcher::normalisePhone($written))->toBe('+255712345678');
})->with([
    '0712 345 678', '0712-345-678', '0712.345.678', '(0712) 345 678', '[0712]345678', '+255 712 345 678', '+255-712-345-678',
    '712345678', '712 345 678', '255712345678', '255 712 345 678', '00255712345678', '00255 (712) 345-678', '  0712345678  ',
]);

test('different numbers stay different and unusable values come back trimmed, unchanged', function () {
    expect(GuardianMatcher::normalisePhone('0713 000 111'))->not->toBe(GuardianMatcher::normalisePhone('0712 345 678'));
    expect(GuardianMatcher::normalisePhone(' call office '))->toBe('call office');
    expect(GuardianMatcher::normalisePhone('0712 345'))->toBe('0712 345');
    expect(GuardianMatcher::normalisePhone('+447911 123 456'))->toBe('+447911123456');
});

test('findMatches finds a guardian whichever way the number is written', function () {
    $g = Guardian::factory()->create(['phone' => '0712 345 678', 'phone_e164' => '+255712345678', 'email' => null]);

    expect(GuardianMatcher::findMatches('00255-712-345-678')->pluck('id')->all())->toBe([$g->id]);
});

test('a bare 9-digit mobile gets +255 but a 9-digit landline or other value is left unchanged', function () {
    expect(GuardianMatcher::normalisePhone('712345678'))->toBe('+255712345678');
    expect(GuardianMatcher::normalisePhone('612-345-678'))->toBe('+255612345678');
    expect(GuardianMatcher::normalisePhone('212345678'))->toBe('212345678');
    expect(GuardianMatcher::normalisePhone(' 27 0123 456 '))->toBe('27 0123 456');
    expect(GuardianMatcher::normalisePhone('812345678'))->toBe('812345678');
    expect(GuardianMatcher::normalisePhone('71234567'))->toBe('71234567');
});

test('another country code, written with + or 00 and any separators, becomes + and 8 to 15 digits', function (string $written, string $canonical) {
    expect(GuardianMatcher::normalisePhone($written))->toBe($canonical);
})->with([
    ['+254 712 345 678', '+254712345678'],
    ['00254712345678', '+254712345678'],
    ['(+254) 712-345-678', '+254712345678'],
    ['00 44 7911 123456', '+447911123456'],
    ['+1.202.555.0143', '+12025550143'],
]);

test('too short, too long or malformed foreign values stay unchanged', function (string $written) {
    expect(GuardianMatcher::normalisePhone($written))->toBe($written);
})->with(['+123 456 7', '001234567', '+1234567890123456', '00 1234 5678 9012 3456', '+25x712345678', '0044', '254-712-345-678-9x']);
