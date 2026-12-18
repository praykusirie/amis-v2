<?php

namespace Tests\Feature\Legacy;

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
        $this->v1Foundation();
        LegacyFixture::fillers(10000, 20000);
        gc_collect_cycles();
        $start = memory_get_usage(true);

        [$code, $out] = $this->v1('students', true);

        $this->assertSame(0, $code, $out);
        $this->assertSame(10035, Student::count());
        $this->assertLessThan(256 * 1024 * 1024, memory_get_peak_usage(true));
        $this->assertLessThan(200 * 1024 * 1024, memory_get_usage(true) - $start);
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
}
