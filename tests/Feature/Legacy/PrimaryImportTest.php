<?php

namespace Tests\Feature\Legacy;

use App\Models\User;
use App\Modules\Core\Models\CurrentLevelTerm;
use App\Modules\Core\Models\Student;
use Illuminate\Support\Facades\DB;
use Tests\Support\LegacyFixture;

class PrimaryImportTest extends LegacyImportTestCase
{
    private function foundation(): void
    {
        $this->v1Foundation();
        $this->v1('students', true);
        $this->primary('structure', true);
    }

    public function test_dry_run_prints_the_header_names_found_per_tab_and_flags_a_missing_one(): void
    {
        $tabs = LegacyFixture::primaryTabs();
        $tabs['Students'][0] = array_values(array_diff($tabs['Students'][0], ['Parent2Email'])) + [99 => 'Surprise'];
        LegacyFixture::workbook($this->xlsx, $tabs);

        [, $out] = $this->primary('structure');

        $this->assertStringContainsString('tab Students: headers=[AdmissionNo,FirstName', $out);
        $this->assertStringContainsString('MISSING=[Parent2Email]', $out);
        $this->assertStringContainsString('UNKNOWN=[Surprise]', $out);
        $this->assertStringContainsString('tab Config: headers=[Key,Value]', $out);
    }

    public function test_structure_checks_tracks_reports_unmapped_classes_and_sets_the_primary_term(): void
    {
        $this->v1Foundation();
        $before = $this->snapshot();
        [, $dry] = $this->primary('structure');
        $this->assertSame($before, $this->snapshot());
        $this->assertStringContainsString('TRACK_MISMATCH 1', $dry);
        $this->assertStringContainsString('CLASS_UNMAPPED 1', $dry);
        $this->assertStringContainsString('primary config: year 2026-2027, current term Term 1 (would set)', $dry);

        $this->primary('structure', true);

        $pointer = CurrentLevelTerm::with('levelTerm.term')->where('level', 'primary')->firstOrFail();
        $this->assertSame('Term 1', $pointer->levelTerm->term->name);
        $after = $this->snapshot();
        $this->primary('structure', true);
        $this->assertSame($after, $this->snapshot());
    }

    public function test_primary_students_get_one_decision_each(): void
    {
        $this->foundation();
        [, $dry] = $this->primary('students');
        $before = Student::count();

        foreach (['ADD 33', 'SKIP_EXISTS 1', 'HOLD_REVIEW 1', 'SKIP_INACTIVE 1', 'BLOCKED 1', 'SKIP_DUPLICATE_ROW 1', 'DOB_INVALID 1', 'SIBLING_SHARED_EMAIL_NOTE 1', 'NAME_SUBSET 1'] as $needle) {
            $this->assertStringContainsString($needle, $dry);
        }
        $this->assertStringContainsString('ids: AMISSTD00004', $dry); // the SKIP_EXISTS child, by id only
        $this->assertSame($before, Student::count());

        $this->primary('students', true);

        $this->assertSame($before + 33, Student::count());
        $zed = Student::where('admission_number', 'AMISSTD00001')->firstOrFail();
        $this->assertSame('2017-12-16', $zed->date_of_birth->toDateString()); // day first
        $this->assertSame('2017-12-14', Student::where('admission_number', 'AMISSTD00008')->firstOrFail()->date_of_birth->toDateString());
        $this->assertNull(Student::where('admission_number', 'AMISSTD00003')->first(), 'the held child was added');
        $this->assertNull(Student::where('admission_number', 'AMISSTD00004')->first(), 'the existing child was added again');
        $this->assertSame(1, Student::where('admission_number', 'like', 'AMISSTD0000%')->where('last_name', 'Alpha')->where('first_name', 'Zed')->count());

        $after = $this->snapshot();
        $this->primary('students', true);
        $this->assertSame($after, $this->snapshot());
    }

    public function test_rerun_of_an_unchanged_tab_is_identical_and_no_child_matches_itself(): void
    {
        $this->foundation();
        $this->primary('students', true);
        $after = $this->snapshot();

        [, $dry] = $this->primary('students');
        $this->primary('students', true);

        $this->assertSame($after, $this->snapshot());
        $this->assertStringContainsString('STUDENT_UNCHANGED 33', $dry);
        $this->assertStringNotContainsString('ADD ', $dry);
        $this->assertStringContainsString('HOLD_REVIEW 1', $dry); // only the held child, not an imported one
        $this->assertStringContainsString('SKIP_EXISTS 1', $dry); // only the v1 child, not an imported one
        $this->assertStringContainsString('SKIP_DUPLICATE_ROW 1', $dry);
    }

    public function test_the_same_child_listed_twice_and_again_in_a_rerun_ends_as_one_student(): void
    {
        $this->foundation();
        $this->primary('students', true);
        $count = fn () => Student::where('first_name', 'Zed')->where('last_name', 'Alpha')->count();
        $this->assertSame(1, $count()); // AMISSTD00001 and the repeated AMISSTD00007

        $tabs = LegacyFixture::primaryTabs();
        $tabs['Students'][] = ['AMISSTD00099', 'Zed', 'Alpha', '16/12/2017', 'M', 'Tanzanian', '', '', '', '', '', '', '', 'Year 1A', 'Numeric', 'Active', ''];
        LegacyFixture::workbook($this->xlsx, $tabs);
        $this->primary('students', true);

        $this->assertSame(1, $count());
        $this->assertNull(Student::where('admission_number', 'AMISSTD00007')->first());
        $this->assertNull(Student::where('admission_number', 'AMISSTD00099')->first());
    }

    public function test_regression_a_second_row_for_an_imported_child_is_not_added_as_new_on_a_rerun(): void
    {
        $this->foundation();
        $this->primary('students', true);
        $before = Student::count();

        $this->primary('students', true);

        $this->assertSame($before, Student::count());
        $this->assertNull(Student::where('admission_number', 'AMISSTD00007')->first());
    }

    public function test_a_sibling_who_shares_an_email_gets_the_same_guardian(): void
    {
        $this->foundation();
        $this->primary('students', true);
        [, $out] = $this->primary('guardians', true);

        $guardians = DB::table('guardians')->where('email', 'sib@example.test')->get();
        $this->assertCount(1, $guardians);
        $this->assertSame(2, DB::table('guardian_student')->where('guardian_id', $guardians[0]->id)->count());
        $this->assertStringContainsString('GUARDIAN_NEW', $out);
        $this->assertStringContainsString('GUARDIAN_MATCHED', $out);
    }

    public function test_staff_flags_become_roles_and_is_admin_waits_for_a_sign_off(): void
    {
        $this->foundation();
        [, $dry] = $this->primary('staff');
        $this->assertStringContainsString('PRIMARY_ISADMIN 1', $dry);
        $this->assertFileExists($this->reviewDir.'/primary-staff-review.csv');

        [, $out] = $this->primary('staff', true);
        $this->assertStringContainsString('REFUSED SIGNOFF_REQUIRED', $out);
        $this->assertNull(User::where('email', 'alice@school.test')->first());

        $signed = $this->reviewDir.'/primary-signed.csv';
        $lines = file($this->reviewDir.'/primary-staff-review.csv', FILE_IGNORE_NEW_LINES);
        file_put_contents($signed, implode("\n", $lines)."\n");
        $csv = str_replace('"choose admin|admin|head_of_primary|skip"', 'x', file_get_contents($signed));
        file_put_contents($signed, preg_replace('/,,\s*$/m', ',,head_of_primary', $csv));

        [$code, $out] = $this->primary('staff', true, ['--sign-off' => $signed]);

        $this->assertSame(0, $code, $out);
        $this->assertSame(['homeroom_teacher'], User::where('email', 'alice@school.test')->firstOrFail()->getRoleNames()->all());
        $this->assertSame(['subject_teacher'], User::where('email', 'cpa@school.test')->firstOrFail()->getRoleNames()->all());
        $boss = User::where('email', 'boss@school.test')->firstOrFail();
        $this->assertSame(['head_of_primary'], $boss->getRoleNames()->all());
        $this->assertEqualsCanonicalizing(['early_years', 'primary'], $boss->sections()->pluck('code')->all());
        $this->assertSame([], User::where('email', 'none@school.test')->firstOrFail()->getRoleNames()->all());
        $this->assertStringContainsString('NO_ROLE 1', $out);
    }

    public function test_a_missing_workbook_is_refused(): void
    {
        [$code, $out] = $this->exec2();

        $this->assertSame(1, $code);
        $this->assertStringContainsString('REFUSED FILE_NOT_FOUND', $out);
    }

    private function exec2(): array
    {
        return $this->primary('structure', false, ['--file' => sys_get_temp_dir().'/nope-'.uniqid().'.xlsx']);
    }
}
