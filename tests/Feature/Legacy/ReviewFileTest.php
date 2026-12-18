<?php

namespace Tests\Feature\Legacy;

use App\Modules\Legacy\Support\LegacyRefused;
use App\Modules\Legacy\Support\ReviewFile;
use Tests\TestCase;

/** [13b L1] A review or sign-off file survives what a spreadsheet does to it. */
class ReviewFileTest extends TestCase
{
    private const HASH = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $f) {
            @unlink($f);
        }
        parent::tearDown();
    }

    private function file(string $body): string
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'review-'.uniqid().'.csv';
        file_put_contents($path, $body);
        $this->files[] = $path;

        return $path;
    }

    /** @return list<array<string, string>> */
    private function plan(): array
    {
        return [
            ['kind' => 'MERGE', 'key' => '48:16', 'proposal' => 'STRONG'],
            ['kind' => 'MERGE', 'key' => '9:12', 'proposal' => 'WEAK'],
            ['kind' => 'PERM', 'key' => '5:trash.purge', 'proposal' => 'grant'],
            ['kind' => 'ALIAS', 'key' => 'alias-u22-u4', 'proposal' => 'yes'],
        ];
    }

    private function body(string $nl = "\n", string $delim = ',', string $merge = '48:16'): string
    {
        $rows = [
            ['kind', 'key', 'decision'],
            ['MERGE', $merge, 'yes'],
            ['MERGE', '9:12', 'no'],
            ['PERM', 'perm-5-trash-purge', 'yes'],
            ['ALIAS', 'alias-u22-u4', 'yes'],
        ];

        return '# plan-hash='.self::HASH.$nl.implode($nl, array_map(fn ($r) => implode($delim, $r), $rows)).$nl;
    }

    /** @return array<string, string> */
    private function decided(string $body): array
    {
        $file = ReviewFile::read($this->file($body));
        $this->assertSame(self::HASH, $file['hash']);

        return ReviewFile::decisions($file['rows'], $this->plan(), ['MERGE_MANUAL'])['decisions'];
    }

    public function test_every_line_ending_a_bom_and_a_semicolon_give_the_same_decisions(): void
    {
        $want = ['MERGE|48:16' => 'yes', 'MERGE|9:12' => 'no', 'PERM|5:trash.purge' => 'yes', 'ALIAS|alias-u22-u4' => 'yes'];
        foreach (["\n", "\r\n", "\r"] as $nl) {
            $this->assertSame($want, $this->decided($this->body($nl)), 'line ending '.bin2hex($nl));
        }
        $this->assertSame($want, $this->decided("\xEF\xBB\xBF".$this->body("\r\n")), 'BOM');
        $this->assertSame($want, $this->decided($this->body("\r\n", ';')), 'semicolon');
        $this->assertSame($want, $this->decided("\xEF\xBB\xBF".$this->body("\r", ';')), 'all at once');
    }

    public function test_the_old_staff_keys_and_the_time_looking_key_are_the_same_key(): void
    {
        $want = ['MERGE|48:16' => 'yes', 'MERGE|9:12' => 'no', 'PERM|5:trash.purge' => 'yes', 'ALIAS|alias-u22-u4' => 'yes'];

        $this->assertSame($want, $this->decided($this->body(merge: '48:16')), 'old key');
        $this->assertSame($want, $this->decided($this->body(merge: '48:16:00')), 'Excel read it as a time');
        $this->assertSame($want, $this->decided($this->body(merge: 'merge-48-16')), 'new key');
    }

    public function test_generated_keys_start_with_a_letter_and_hold_only_letters_digits_and_hyphens(): void
    {
        foreach ($this->plan() as $row) {
            $this->assertMatchesRegularExpression('/^[a-z][a-z0-9-]*$/', ReviewFile::displayKey($row['kind'], $row['key']));
        }
        $this->assertSame('merge-48-16', ReviewFile::displayKey('MERGE', '48:16'));
        $this->assertSame('perm-5-trash-purge', ReviewFile::displayKey('PERM', '5:trash.purge'));
        $this->assertSame('opt-igcse-physics', ReviewFile::displayKey('OPT', 'opt-igcse-physics'));
    }

    public function test_a_hand_added_manual_merge_row_is_accepted_in_both_forms(): void
    {
        foreach (['10:11', '10:11:00', 'merge-manual-10-11'] as $key) {
            $file = ReviewFile::read($this->file('# plan-hash='.self::HASH."\nkind,key,decision\nMERGE_MANUAL,{$key},yes\n"));
            $d = ReviewFile::decisions($file['rows'], $this->plan(), ['MERGE_MANUAL'])['decisions'];
            $this->assertSame(['MERGE_MANUAL|10:11' => 'yes'], $d, $key);
        }
    }

    public function test_a_key_the_plan_does_not_know_is_refused_with_the_number_of_such_rows(): void
    {
        $file = ReviewFile::read($this->file('# plan-hash='.self::HASH."\nkind,key,decision\nALIAS,alias-u1-u2,yes\nALIAS,alias-u3-u4,yes\nMERGE,48:16,yes\n"));

        try {
            ReviewFile::decisions($file['rows'], $this->plan());
            $this->fail('accepted');
        } catch (LegacyRefused $e) {
            $this->assertSame('SIGNOFF_UNKNOWN_KEY 2', $e->reason);
        }
    }

    public function test_incomplete_names_the_kind_the_count_and_the_keys(): void
    {
        $file = ReviewFile::read($this->file('# plan-hash='.self::HASH."\nkind,key,decision\nMERGE,48:16,yes\nMERGE,9:12,\nALIAS,alias-u22-u4,maybe\n"));
        $d = ReviewFile::decisions($file['rows'], $this->plan())['decisions'];

        try {
            ReviewFile::requireDecisions($d, $this->plan(), 'ALIAS', ['yes', 'no']);
            $this->fail('accepted');
        } catch (LegacyRefused $e) {
            $this->assertSame('SIGNOFF_INCOMPLETE ALIAS 1 [alias-u22-u4]', $e->reason);
        }
        try {
            ReviewFile::requireDecisions($d, $this->plan(), 'MERGE', ['yes', 'no']);
            $this->fail('accepted');
        } catch (LegacyRefused $e) {
            $this->assertSame('SIGNOFF_INCOMPLETE MERGE 1 [merge-9-12]', $e->reason);
        }
    }

    public function test_a_file_without_a_hash_or_a_missing_file_is_refused(): void
    {
        $this->expectException(LegacyRefused::class);
        $this->expectExceptionMessage('SIGNOFF_NO_HASH');
        ReviewFile::read($this->file("kind,key,decision\n"));
    }

    public function test_the_spreadsheet_hash_line_with_trailing_cells_still_reads(): void
    {
        $file = ReviewFile::read($this->file('# plan-hash='.self::HASH.",,,\r\nkind,key,decision\r\n,,\r\nALIAS,alias-u22-u4,yes\r\n,,\r\n"));

        $this->assertSame(self::HASH, $file['hash']);
        $this->assertCount(1, $file['rows']);
    }
}
