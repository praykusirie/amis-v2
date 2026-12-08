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
