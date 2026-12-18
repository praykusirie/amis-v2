<?php

namespace Tests\Feature\Legacy;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Support\LegacyFixture;

class PhoneAndActivationTest extends LegacyImportTestCase
{
    private function phones(): void
    {
        $this->v1Foundation();
        $this->v1('students', true);
        $v1 = DB::connection('legacy');
        // Four students, one number written four ways. Emails removed so only the phone can match.
        foreach ([1 => '0712 345 678', 2 => '+255 712-345-678', 3 => '255712345678', 9 => '00255 (712) 345 678'] as $id => $phone) {
            $v1->table('students')->where('id', $id)->update(['parent_1_name' => "Parent {$id}", 'parent_1_phone' => $phone, 'parent_1_email' => null]);
        }
        $v1->table('students')->where('id', 1000)->update(['parent_1_name' => 'Other Parent', 'parent_1_phone' => '0713 000 111', 'parent_1_email' => null]);
        $v1->table('students')->where('id', 1001)->update(['parent_1_name' => 'Odd Parent', 'parent_1_phone' => 'call office', 'parent_1_email' => null]);
    }

    public function test_one_number_in_four_written_forms_is_one_guardian_and_two_numbers_stay_two(): void
    {
        $this->phones();

        [$code, $out] = $this->v1('guardians', true);

        $this->assertSame(0, $code, $out);
        $same = DB::table('guardians')->where('phone_e164', '+255712345678')->get();
        $this->assertCount(1, $same);
        $this->assertSame(4, DB::table('guardian_student')->where('guardian_id', $same[0]->id)->count());
        $this->assertContains($same[0]->phone, ['0712 345 678', '+255 712-345-678', '255712345678', '00255 (712) 345 678'], 'the raw value is kept for display');
        $other = DB::table('guardians')->where('phone_e164', '+255713000111')->get();
        $this->assertCount(1, $other);
        $this->assertSame('0713 000 111', $other[0]->phone);
        $this->assertSame(3, DB::table('guardians')->count());
    }

    public function test_an_unusable_phone_is_counted_by_shape_and_never_printed_and_is_not_matched(): void
    {
        $this->phones();

        [, $dry] = $this->v1('guardians');
        [, $out] = $this->v1('guardians', true);
        $summary = file_get_contents($this->reviewDir.'/summary-v1-guardians-apply.txt');

        foreach ([$dry, $out, $summary] as $text) {
            $this->assertStringContainsString('phone_shapes', $text);
            $this->assertStringContainsString('aaaa_aaaaaa', $text);
            $this->assertStringNotContainsString('call office', $text);
            $this->assertStringNotContainsString('345 678', $text);
            $this->assertStringNotContainsString('712345678', $text);
        }
        $odd = DB::table('guardians')->where('phone', 'call office')->first();
        $this->assertNotNull($odd, 'the raw value is kept');
        $this->assertNull($odd->phone_e164);
    }

    public function test_a_bare_nine_digit_mobile_matches_but_a_nine_digit_landline_is_unmatched_and_shape_counted(): void
    {
        $this->phones();
        $v1 = DB::connection('legacy');
        $v1->table('students')->where('id', 9)->update(['parent_1_phone' => '712 345 678']);
        $v1->table('students')->where('id', 1001)->update(['parent_1_phone' => '272 545 678']);

        [$code, $out] = $this->v1('guardians', true);

        $this->assertSame(0, $code, $out);
        $this->assertCount(1, DB::table('guardians')->where('phone_e164', '+255712345678')->get());
        $odd = DB::table('guardians')->where('phone', '272 545 678')->first();
        $this->assertNotNull($odd);
        $this->assertNull($odd->phone_e164);
        $this->assertStringContainsString('ddd_ddd_ddd', $out);
        $this->assertStringNotContainsString('272', $out);
    }

    /** @param array<int, string> $phones student id => phone field */
    private function importWith(array $phones): string
    {
        $this->phones();
        foreach ($phones as $id => $phone) {
            DB::connection('legacy')->table('students')->where('id', $id)->update(['parent_1_phone' => $phone]);
        }
        [$code, $out] = $this->v1('guardians', true);
        $this->assertSame(0, $code, $out);

        return $out;
    }

    public function test_several_numbers_in_one_field_use_the_first_usable_one_and_keep_the_whole_text(): void
    {
        $forms = [1 => '0712 345 678 / 0713 000 111', 2 => '0712345678, 0713000111', 3 => '+255 712 345 678; 0713000111', 9 => '0712-345-678 & 0713000111'];
        $this->importWith($forms + [1000 => 'n/a, 0713 000 111']);

        $g = DB::table('guardians')->where('phone_e164', '+255712345678')->get();
        $this->assertCount(1, $g);
        $this->assertSame(4, DB::table('guardian_student')->where('guardian_id', $g[0]->id)->count());
        $this->assertContains($g[0]->phone, $forms, 'the whole original text is kept');
        // student 1000: first part is junk, the second is usable
        $this->assertSame(1, DB::table('guardians')->where('phone_e164', '+255713000111')->count());
    }

    public function test_and_or_and_line_breaks_also_separate_numbers(): void
    {
        $this->importWith([1 => '0712345678 and 0713000111', 2 => '0712345678 OR 0713000111', 3 => "0712345678\n0713000111", 9 => '0712345678 AND 0713000111']);

        $g = DB::table('guardians')->where('phone_e164', '+255712345678')->get();
        $this->assertCount(1, $g);
        $this->assertSame(4, DB::table('guardian_student')->where('guardian_id', $g[0]->id)->count());
    }

    public function test_when_no_number_in_the_field_is_usable_only_the_shape_is_reported(): void
    {
        $out = $this->importWith([1001 => 'call office or ask / 12345']);

        $odd = DB::table('guardians')->where('phone', 'call office or ask / 12345')->first();
        $this->assertNotNull($odd);
        $this->assertNull($odd->phone_e164);
        $this->assertStringContainsString('phone_shapes', $out);
        $this->assertStringNotContainsString('12345', $out);
        $this->assertStringNotContainsString('office', $out);
    }

    public function test_foreign_numbers_in_different_written_forms_are_one_guardian(): void
    {
        $this->importWith([1 => '+254 712 345 678', 2 => '00254712345678', 3 => '(+254) 712-345-678', 9 => '0712 345 678 / +254712345678']);

        $g = DB::table('guardians')->where('phone_e164', '+254712345678')->get();
        $this->assertCount(1, $g);
        $this->assertSame(3, DB::table('guardian_student')->where('guardian_id', $g[0]->id)->count());
        $this->assertSame(1, DB::table('guardians')->where('phone_e164', '+255712345678')->count(), 'student 9 uses its first (Tanzanian) number');
    }

    public function test_multi_number_and_foreign_phones_rerun_gives_identical_state(): void
    {
        $this->importWith([1 => '0712 345 678 / 0713 000 111', 2 => '+254 712 345 678', 3 => '00254712345678', 9 => 'n/a, 0713000111']);
        $after = $this->snapshot();

        $this->v1('guardians', true);

        $this->assertSame($after, $this->snapshot());
    }

    public function test_phone_matching_run_twice_gives_identical_state(): void
    {
        $this->phones();
        $this->v1('guardians', true);
        $after = $this->snapshot();

        $this->v1('guardians', true);

        $this->assertSame($after, $this->snapshot());
    }

    public function test_imported_v1_staff_are_inactive_until_activate_is_given(): void
    {
        $this->v1Foundation();
        $path = $this->signedStaffFile(['MERGE' => 'yes']);

        [, $out] = $this->v1('staff', true, ['--sign-off' => $path]);

        $this->assertStringContainsString('CREATED_INACTIVE_UNTIL_ACTIVATED', $out);
        $this->assertGreaterThan(0, User::where('id', '!=', $this->actor->id)->count());
        $this->assertSame(0, User::where('id', '!=', $this->actor->id)->where('is_active', true)->count());
    }

    public function test_activate_keeps_source_active_accounts_active_and_inactive_ones_inactive(): void
    {
        $this->v1Foundation();
        $path = $this->signedStaffFile(['MERGE' => 'yes']);

        [, $out] = $this->v1('staff', true, ['--sign-off' => $path, '--activate' => true]);

        $this->assertStringNotContainsString('CREATED_INACTIVE_UNTIL_ACTIVATED', $out);
        $this->assertTrue(User::where('email', 'officer@school.test')->firstOrFail()->is_active);
        $this->assertFalse(User::where('email', 'inna@school.test')->firstOrFail()->is_active);
    }

    public function test_imported_primary_staff_are_inactive_by_default_and_active_with_the_flag(): void
    {
        $this->v1Foundation();
        $this->v1('students', true);
        $this->primary('structure', true);
        $tabs = LegacyFixture::primaryTabs();
        $tabs['Staff'][3][2] = 'FALSE'; // no IsAdmin row, so no sign-off is needed
        LegacyFixture::workbook($this->xlsx, $tabs);

        [, $out] = $this->primary('staff', true);

        $this->assertStringContainsString('CREATED_INACTIVE_UNTIL_ACTIVATED 4', $out);
        $this->assertFalse(User::where('email', 'alice@school.test')->firstOrFail()->is_active);
        $this->assertFalse(User::where('email', 'cpa@school.test')->firstOrFail()->is_active);
    }

    public function test_primary_staff_with_the_flag_are_active(): void
    {
        $this->v1Foundation();
        $this->v1('students', true);
        $this->primary('structure', true);
        $tabs = LegacyFixture::primaryTabs();
        $tabs['Staff'][3][2] = 'FALSE';
        LegacyFixture::workbook($this->xlsx, $tabs);

        $this->primary('staff', true, ['--activate' => true]);

        $this->assertTrue(User::where('email', 'alice@school.test')->firstOrFail()->is_active);
    }
}
