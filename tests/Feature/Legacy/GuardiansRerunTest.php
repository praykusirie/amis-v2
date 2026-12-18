<?php

namespace Tests\Feature\Legacy;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\LegacyFixture;

/** [13b L4] A rerun that has nothing to do writes nothing: no map row, no audit row, whatever category the first run saw. */
class GuardiansRerunTest extends LegacyImportTestCase
{
    /** @return array<string, string> table => row count and content hash, timestamps included */
    private function full(): array
    {
        $out = [];
        foreach (['users', 'students', 'student_enrollments', 'guardians', 'guardian_student', 'legacy_id_map', 'audit_events'] as $t) {
            $rows = DB::table($t)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
            $out[$t] = count($rows).':'.md5(json_encode($rows));
        }

        return $out;
    }

    public function test_guardians_rerun_is_fully_quiet_for_every_category(): void
    {
        $tabs = LegacyFixture::primaryTabs();
        // Fillers start at row index 10: [adm, first, last, dob, gender, nationality, email, p1 first, p1 last, phone, p2 first, p2 last, p2 phone, class, track, status, p2 email]
        $set = function (int $i, array $cells) use (&$tabs): void {
            foreach ($cells as $col => $v) {
                $tabs['Students'][10 + $i][$col] = $v;
            }
        };
        $set(0, [6 => 'new.parent@example.test', 7 => 'Nia', 8 => 'Newparent', 9 => '0766000001', 10 => 'Nia2', 11 => 'Newparent', 12 => '0766000001', 16 => 'new.parent@example.test']); // same contact for both parents
        $set(1, [6 => 'mushi.parent@example.test', 7 => 'Mix', 8 => 'Up', 9 => '0712000001', 10 => '', 11 => '', 12 => '']); // phone of one guardian, email of another: ambiguous
        $set(2, [6 => '', 7 => '', 8 => '', 9 => '', 10 => '', 11 => '', 12 => '']); // nobody: empty
        $set(3, [6 => 'sib@example.test', 7 => 'Pa', 8 => 'Alpha', 9 => '0712000001']); // a sibling of an earlier child: matched
        LegacyFixture::workbook($this->xlsx, $tabs);
        $this->v1Foundation();
        $this->v1('students', true);
        $this->v1('guardians', true);
        $this->primary('structure', true);
        $this->primary('students', true);
        Carbon::setTestNow('2026-12-20 10:00:00');
        [, $first] = $this->primary('guardians', true);
        foreach (['GUARDIAN_NEW', 'GUARDIAN_MATCHED', 'SAME_CONTACT_TWO_PARENTS', 'GUARDIAN_AMBIGUOUS', 'GUARDIAN_EMPTY'] as $code) {
            $this->assertStringContainsString($code, $first, "the first run must produce {$code}");
        }
        $before = $this->full();

        Carbon::setTestNow('2026-12-20 12:00:00');
        [, $second] = $this->primary('guardians', true);

        $this->assertSame($before, $this->full());
        $this->assertStringNotContainsString('GUARDIAN_NEW', $second);
        $this->assertStringNotContainsString('SAME_CONTACT_TWO_PARENTS', $second);
        Carbon::setTestNow();
    }

    public function test_a_state_written_by_the_old_importer_heals_once_without_an_audit_row_and_then_stays_quiet(): void
    {
        $tabs = LegacyFixture::primaryTabs();
        $tabs['Students'][10][6] = 'new.parent@example.test';
        $tabs['Students'][10][9] = '0766000001';
        $tabs['Students'][10][12] = '0766000001';
        $tabs['Students'][10][10] = 'Nia2';
        LegacyFixture::workbook($this->xlsx, $tabs);
        $this->v1Foundation();
        $this->primary('structure', true);
        $this->primary('students', true);
        Carbon::setTestNow('2026-12-20 10:00:00');
        $this->primary('guardians', true);
        // What 13a left behind: the second parent with the same contact has no map row.
        DB::table('legacy_id_map')->where('entity', 'guardian_link')->where('legacy_id', 'like', '%:2')->delete();
        $audits = DB::table('audit_events')->count();

        Carbon::setTestNow('2026-12-20 12:00:00');
        $this->primary('guardians', true);
        $this->assertSame($audits, DB::table('audit_events')->count(), 'healing writes map rows only');

        $after = $this->full();
        Carbon::setTestNow('2026-12-20 14:00:00');
        $this->primary('guardians', true);
        $this->assertSame($after, $this->full());
        Carbon::setTestNow();
    }
}
