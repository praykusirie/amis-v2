<?php

namespace Tests\Unit\Core;

use App\Modules\Core\Support\DobParser;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class DobParserTest extends TestCase
{
    public function test_parses_valid_day_first_date(): void
    {
        $result = DobParser::parse('16/12/2017');

        $this->assertSame(2017, $result->year);
        $this->assertSame(12, $result->month);
        $this->assertSame(16, $result->day);
    }

    public function test_rejects_impossible_day_31_february(): void
    {
        $this->expectException(InvalidArgumentException::class);

        DobParser::parse('31/02/2017');
    }

    public function test_rejects_month_first_format(): void
    {
        $this->expectException(InvalidArgumentException::class);

        DobParser::parse('12/16/2017');
    }

    public function test_accepts_iso_format(): void
    {
        $result = DobParser::parse('2017-12-16');

        $this->assertSame('2017-12-16', $result->format('Y-m-d'));
    }

    public function test_rejects_empty_string(): void
    {
        $this->expectException(InvalidArgumentException::class);

        DobParser::parse('');
    }

    public function test_parses_first_of_month(): void
    {
        $result = DobParser::parse('01/01/2010');

        $this->assertSame(2010, $result->year);
        $this->assertSame(1, $result->month);
        $this->assertSame(1, $result->day);
    }
}
