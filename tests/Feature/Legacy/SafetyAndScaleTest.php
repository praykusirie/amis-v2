<?php

namespace Tests\Feature\Legacy;

use App\Models\User;
use App\Modules\Core\Models\Student;
use Illuminate\Support\Facades\DB;
use Tests\Support\LegacyFixture;

/** Privacy, review files, query growth, scale and adversarial inputs for the legacy import. */
class SafetyAndScaleTest extends LegacyImportTestCase
{
    private function everything(): string
    {
        $out = '';
        $this->v1Foundation();
        $signed = $this->signedStaffFile(['MERGE' => 'yes']);
        foreach ([['staff', ['--sign-off' => $signed]], ['students', []], ['guardians', []]] as [$step, $o]) {
            $out .= $this->v1($step, false, $o)[1].$this->v1($step, true, $o)[1];
        }
        foreach (['structure', 'staff', 'students', 'guardians'] as $step) {
            $out .= $this->primary($step)[1].$this->primary($step, true)[1];
        }

        return $out;
    }

    public function test_no_personal_data_in_console_output_or_summary_files(): void
    {
        $out = $this->everything();
        foreach (glob($this->reviewDir.'/summary-*.txt') as $f) {
            $out .= file_get_contents($f);
        }
        $this->assertNotSame('', $out);
        foreach (LegacyFixture::PII as $secret) {
            $this->assertStringNotContainsString($secret, $out, 'personal data leaked');
        }
    }

    public function test_a_forced_failure_prints_no_message_and_no_personal_data(): void
    {
        $this->v1Foundation();
        $signed = $this->signedStaffFile(['MERGE' => 'yes']);
        DB::listen(function ($q): void {
            if (str_contains($q->sql, 'insert into `students`')) {
                throw new \RuntimeException('boom for Ann Mushi ann@secret.test');
            }
        });
        $this->v1('staff', true, ['--sign-off' => $signed]);
        [$code, $out] = $this->v1('students', true);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('ERROR RuntimeException', $out);
        $this->assertStringNotContainsString('Ann Mushi', $out);
        $this->assertStringNotContainsString('secret.test', $out);
    }

    public function test_review_files_are_written_only_to_the_review_dir_and_never_printed(): void
    {
        $this->v1Foundation();
        [, $out] = $this->v1('staff');

        $this->assertFileExists($this->reviewDir.'/staff-review.csv');
        $this->assertStringContainsString('Malkia Godwin', file_get_contents($this->reviewDir.'/staff-review.csv'));
        $this->assertStringNotContainsString('Malkia', $out);
        $this->assertSame([], glob(storage_path('legacy-review*')) ?: []);
        $this->assertSame([], glob(base_path('*review*.csv')) ?: []);
    }

    public function test_query_count_is_per_chunk_not_per_row(): void
    {
        $this->v1Foundation();
        $count = function (): int {
            $n = 0;
            DB::listen(function ($q) use (&$n): void {
                if ($q->connectionName !== 'legacy') {
                    $n++;
                }
            });
            $this->v1('students', true, ['--chunk' => 50]);

            return $n;
        };
        $small = $count(); // 35 students, 1 chunk
        LegacyFixture::fillers(400, 5000);
        $big = $count(); // 400 new students, 8 chunks

        $this->assertSame(435, Student::count());
        $this->assertLessThan(400 / 4, $big, "queries grew with rows: {$small} -> {$big}");
        $this->assertLessThan($small * 12, $big);
    }

    public function test_ten_thousand_students_stay_under_256_mb(): void
    {
        // The suite process is shared and already large, so the limit is lifted here and the importer's own growth is measured.
        ini_set('memory_limit', '1G');
        $this->v1Foundation();
        LegacyFixture::fillers(10000, 20000);
        gc_collect_cycles();
        memory_reset_peak_usage();
        $start = memory_get_usage();

        [$code, $out] = $this->v1('students', true);
        $growth = memory_get_peak_usage() - $start;
        // The limit stays lifted: the suite process is already above the old one, so restoring it would fail.

        $this->assertSame(0, $code, $out);
        $this->assertSame(10035, Student::count());
        $this->assertLessThan(256 * 1024 * 1024, $growth, 'importer peak growth in bytes: '.$growth);
    }

    public function test_adversarial_chunk_size_one_equals_chunk_size_200(): void
    {
        $this->v1Foundation();
        $this->v1('students', true, ['--chunk' => 1]);
        $one = Student::orderBy('admission_number')->pluck('first_name', 'admission_number')->all();
        $enrol = DB::table('student_enrollments')->count();

        DB::table('student_enrollments')->delete();
        DB::table('legacy_id_map')->where('entity', 'student')->delete();
        DB::table('students')->delete();
        $this->v1('students', true, ['--chunk' => 200]);

        $this->assertSame($one, Student::orderBy('admission_number')->pluck('first_name', 'admission_number')->all());
        $this->assertSame($enrol, DB::table('student_enrollments')->count());
    }

    public function test_adversarial_a_duplicate_admission_number_is_held_not_imported_twice(): void
    {
        $this->v1Foundation();
        LegacyFixture::insert('students', ['id' => 3000, 'admission_no' => 'adm001', 'full_name' => 'Other Person', 'class_id' => 1, 'dob' => '2012-01-01', 'gender' => 'F']);
        LegacyFixture::insert('student_enrollments', ['id' => 3000, 'student_id' => 3000, 'academic_year_id' => 2, 'class_id' => 1, 'status' => 'Active']);

        [, $out] = $this->v1('students', true);

        $this->assertStringContainsString('ADMISSION_CLASH 1', $out);
        $this->assertSame(1, Student::whereRaw('LOWER(admission_number) = ?', ['adm001'])->count());
        $this->assertNull(Student::where('last_name', 'Person')->first());
    }

    public function test_adversarial_a_five_thousand_character_name_is_held_and_nothing_is_cut(): void
    {
        $this->v1Foundation();
        LegacyFixture::insert('students', ['id' => 3001, 'admission_no' => 'LONG1', 'full_name' => 'Long '.str_repeat('x', 5000), 'class_id' => 1, 'dob' => '2012-01-01', 'gender' => 'F']);
        LegacyFixture::insert('student_enrollments', ['id' => 3001, 'student_id' => 3001, 'academic_year_id' => 2, 'class_id' => 1, 'status' => 'Active']);

        [$code, $out] = $this->v1('students', true);

        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('NAME_TOO_LONG 1', $out);
        $this->assertNull(Student::where('admission_number', 'LONG1')->first());
    }

    public function test_adversarial_sql_and_formula_text_in_a_name_is_stored_as_plain_text(): void
    {
        $this->v1Foundation();
        LegacyFixture::insert('students', ['id' => 3002, 'admission_no' => 'EVIL1', 'full_name' => "Rob'; DROP TABLE students;-- =CMD", 'class_id' => 1, 'dob' => '2012-01-01', 'gender' => 'M']);
        LegacyFixture::insert('student_enrollments', ['id' => 3002, 'student_id' => 3002, 'academic_year_id' => 2, 'class_id' => 1, 'status' => 'Active']);

        $this->v1('students', true);

        $this->assertSame('=CMD', Student::where('admission_number', 'EVIL1')->value('last_name'));
        $this->assertGreaterThan(30, Student::count());
    }

    public function test_adversarial_a_crash_part_way_resumes_to_the_same_result(): void
    {
        $this->v1Foundation();
        $this->v1('students', true);
        $clean = Student::count();
        DB::table('student_enrollments')->delete();
        DB::table('legacy_id_map')->where('entity', 'student')->delete();
        DB::table('students')->delete();

        $hits = 0;
        DB::listen(function ($q) use (&$hits): void {
            if (str_contains($q->sql, 'insert into `student_enrollments`') && ++$hits === 2) {
                throw new \RuntimeException('crash');
            }
        });
        [$code] = $this->v1('students', true, ['--chunk' => 10]);
        $this->assertSame(1, $code);
        $partial = Student::count();
        $this->assertGreaterThan(0, $partial);
        $this->assertLessThan($clean, $partial);
        $this->assertSame($partial, DB::table('student_enrollments')->count(), 'a chunk was half written');

        $hits = -1000;
        [$code] = $this->v1('students', true, ['--chunk' => 10]);

        $this->assertSame(0, $code);
        $this->assertSame($clean, Student::count());
        $this->assertSame($clean, DB::table('student_enrollments')->count());
    }

    public function test_adversarial_dry_run_of_every_step_writes_nothing_and_refused_runs_write_nothing(): void
    {
        $this->v1Foundation();
        $before = $this->snapshot();
        foreach (['structure', 'staff', 'students', 'guardians'] as $step) {
            $this->v1($step);
        }
        $this->assertSame($before, $this->snapshot());

        $this->actor->update(['is_active' => false]);
        [$code] = $this->v1('students', true);
        $this->assertNotSame(0, $code);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_review_findings_a_past_year_is_closed_even_when_its_level_terms_already_exist(): void
    {
        $this->v1Foundation();
        $past = DB::table('academic_years')->where('year_label', '2025-2026')->value('id');
        $termIds = DB::table('terms')->where('academic_year_id', $past)->pluck('id');
        DB::table('level_terms')->whereIn('term_id', $termIds)->update(['status' => 'open', 'is_locked' => false]);

        [, $out] = $this->v1('terms', true);

        $this->assertSame(0, DB::table('level_terms')->whereIn('term_id', $termIds)->where('status', '!=', 'closed')->count());
        $this->assertStringContainsString('PAST_TERM_CLOSED', $out);
    }

    public function test_review_findings_a_second_v1_student_with_a_taken_admission_number_is_held_on_a_rerun(): void
    {
        $this->v1Foundation();
        $this->v1('students', true);
        LegacyFixture::insert('students', ['id' => 3100, 'admission_no' => 'ADM001', 'full_name' => 'Late Comer', 'class_id' => 1, 'dob' => '2012-01-01', 'gender' => 'F']);
        LegacyFixture::insert('student_enrollments', ['id' => 3100, 'student_id' => 3100, 'academic_year_id' => 2, 'class_id' => 1, 'status' => 'Active']);
        $before = Student::count();

        [$code, $out] = $this->v1('students', true);

        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('ADMISSION_CLASH 1', $out);
        $this->assertSame($before, Student::count());
    }

    public function test_review_findings_two_primary_children_with_one_name_and_different_birthdays_go_to_review(): void
    {
        $this->v1Foundation();
        $this->v1('students', true);
        $this->primary('structure', true);
        $tabs = LegacyFixture::primaryTabs();
        $tabs['Students'][] = ['AMISSTD00050', 'Zed', 'Alpha', '01/01/2015', 'M', 'Tanzanian', '', '', '', '', '', '', '', 'Year 1A', 'Numeric', 'Active', ''];
        LegacyFixture::workbook($this->xlsx, $tabs);

        [, $out] = $this->primary('students', true);

        $this->assertStringContainsString('SAME_NAME_DIFFERENT_DOB 1', $out);
        $this->assertNull(Student::where('admission_number', 'AMISSTD00050')->first());
    }

    public function test_review_findings_spreadsheet_formulas_in_review_cells_are_neutralised(): void
    {
        LegacyFixture::insert('users', ['id' => 20, 'full_name' => '=HYPERLINK("http://x")', 'email' => 'formula@school.test', 'role' => 'admission_officer', 'is_active' => 1]);
        LegacyFixture::insert('user_permissions', ['user_id' => 20, 'perm' => 'students.delete']);
        $this->v1Foundation();
        $this->v1('staff');

        $csv = file_get_contents($this->reviewDir.'/staff-review.csv');
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString(',"=HYPERLINK', $csv);
        $this->assertStringNotContainsString(',=HYPERLINK', $csv);
    }

    public function test_review_findings_a_sheet_without_a_header_row_prints_no_cell_values(): void
    {
        $tabs = LegacyFixture::primaryTabs();
        $tabs['Students'][0] = ['Ann', 'Mushi', 'ann.mushi@example.test'];
        LegacyFixture::workbook($this->xlsx, $tabs);

        [, $out] = $this->primary('structure');

        $this->assertStringContainsString('HEADER_ROW_SUSPECT', $out);
        $this->assertStringNotContainsString('Mushi', $out);
        $this->assertStringNotContainsString('example.test', $out);
    }

    public function test_review_findings_a_forged_manual_merge_cannot_drop_an_account_into_itself(): void
    {
        $this->v1Foundation();
        $path = $this->signedStaffFile(['MERGE' => 'yes']);
        $h = fopen($path, 'rb');
        fgets($h);
        $cols = fgetcsv($h);
        fclose($h);
        $o = fopen($path, 'ab');
        fputcsv($o, array_map(fn ($c) => match ($c) {
            'kind' => 'MERGE_MANUAL', 'key' => '4:4', 'decision' => 'yes', default => ''
        }, $cols));
        fclose($o);

        [, $out] = $this->v1('staff', true, ['--sign-off' => $path]);

        $this->assertStringContainsString('SIGNOFF_MANUAL_MERGE_REFUSED 1', $out);
        $this->assertNotNull(User::where('email', 'head@school.test')->first());
    }

    public function test_review_findings_a_staff_email_listed_twice_in_the_primary_tab_is_reported(): void
    {
        $this->v1Foundation();
        $tabs = LegacyFixture::primaryTabs();
        $tabs['Staff'][] = ['alice@school.test', 'Alice Again', 'TRUE', 'FALSE', '', '', 'FALSE', 'TRUE'];
        LegacyFixture::workbook($this->xlsx, $tabs);

        [, $out] = $this->primary('staff');

        $this->assertStringContainsString('STAFF_DUPLICATE_EMAIL 1', $out);
        $this->assertStringNotContainsString('alice@school.test', $out);
    }
}
