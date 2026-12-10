<?php

use App\Modules\Imports\Support\TeachingLoadCellParser;

test('a_and_b_expansion', function () {
    $result = TeachingLoadCellParser::parseSubjectCell('Chemistry Year 10 A&B');

    expect($result)->not->toBeNull();
    expect($result['subject'])->toBe('Chemistry');
    expect($result['expansions'])->toHaveCount(1);
    expect($result['expansions'][0]['year'])->toBe(10);
    expect($result['expansions'][0]['streams'])->toBe(['A', 'B']);
});

test('year_12_and_13_expansion', function () {
    $result = TeachingLoadCellParser::parseSubjectCell('Statistics Year 12 & 13');

    expect($result)->not->toBeNull();
    expect($result['subject'])->toBe('Statistics');
    expect($result['expansions'])->toHaveCount(2);
    expect($result['expansions'][0])->toBe(['year' => 12, 'streams' => []]);
    expect($result['expansions'][1])->toBe(['year' => 13, 'streams' => []]);
});

test('year_with_no_stream_means_all_streams', function () {
    $result = TeachingLoadCellParser::parseSubjectCell('English Year 7');

    expect($result)->not->toBeNull();
    expect($result['subject'])->toBe('English');
    expect($result['expansions'])->toHaveCount(1);
    expect($result['expansions'][0]['year'])->toBe(7);
    expect($result['expansions'][0]['streams'])->toBe([]);
});

test('compact_format_swahili_8b', function () {
    $result = TeachingLoadCellParser::parseSubjectCell('Swahili 8B');

    expect($result)->not->toBeNull();
    expect($result['subject'])->toBe('Swahili');
    expect($result['expansions'][0])->toBe(['year' => 8, 'streams' => ['B']]);
});

test('compact_year_keyword_attached_stream', function () {
    $result = TeachingLoadCellParser::parseSubjectCell('Science year 9A');

    expect($result)->not->toBeNull();
    expect($result['subject'])->toBe('Science');
    expect($result['expansions'][0])->toBe(['year' => 9, 'streams' => ['A']]);
});

test('honorific_mr_stripped', function () {
    $result = TeachingLoadCellParser::stripHonorifics('Mr. John Smith');
    expect($result)->toBe('John Smith');
});

test('honorific_coach_stripped', function () {
    $result = TeachingLoadCellParser::stripHonorifics('Coach Alice Brown');
    expect($result)->toBe('Alice Brown');
});

test('trailing_bracket_note_stripped', function () {
    $result = TeachingLoadCellParser::stripHonorifics('Jane Doe (Part-time)');
    expect($result)->toBe('Jane Doe');
});

test('blank_name_continuation_row_detected_via_serial', function () {
    expect(TeachingLoadCellParser::isNewBlock('1'))->toBeTrue();
    expect(TeachingLoadCellParser::isNewBlock('2'))->toBeTrue();
    expect(TeachingLoadCellParser::isNewBlock(''))->toBeFalse();
    expect(TeachingLoadCellParser::isNewBlock(null))->toBeFalse();
    expect(TeachingLoadCellParser::isNewBlock('ABC'))->toBeFalse();
});

test('unparseable_cell_returns_null', function () {
    expect(TeachingLoadCellParser::parseSubjectCell('Some cell with no year info'))->toBeNull();
    expect(TeachingLoadCellParser::parseSubjectCell(''))->toBeNull();
    expect(TeachingLoadCellParser::parseSubjectCell('Mathematics'))->toBeNull();
});

test('slash_separator_in_streams', function () {
    $result = TeachingLoadCellParser::parseSubjectCell('Biology Year 11 A/B');

    expect($result)->not->toBeNull();
    expect($result['expansions'][0]['streams'])->toBe(['A', 'B']);
});
