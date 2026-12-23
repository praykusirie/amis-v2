<?php

namespace Tests\Feature\Legacy;

use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Subject;
use App\Modules\Legacy\Support\TargetGuard;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\Support\LegacyFixture;

/** The 13b probe is read-only and prints counts, labels from small sets, shapes and legacy ids, never a name. */
class ProbeTest extends LegacyImportTestCase
{
    /** Strings the probe must never print, from the fixtures. */
    private const SECRET = ['Malkia', 'Godwin', 'Not Inprimary', 'notinprimary@school.test', 'Zzyzx', 'Pa Alpha', 'alice@school.test', 'ghost@school.test', 'cpa@school.test', 'Secret Person'];

    /** @return array{0: int, 1: string} */
    private function probe(string $source, array $opts = []): array
    {
        $out = new BufferedOutput;
        $code = Artisan::call('legacy:probe', ['--source' => $source, '--confirm-target' => TargetGuard::connectedDatabase()] + $opts, $out);

        return [$code, $out->fetch()];
    }

    private function seedV1Teaching(): void
    {
        $now = now();
        DB::table('legacy_id_map')->insert([
            ['source' => 'v1', 'entity' => 'academic_year', 'legacy_id' => '2', 'new_id' => 1, 'checksum' => null, 'created_at' => $now, 'updated_at' => $now],
            ['source' => 'v1', 'entity' => 'user', 'legacy_id' => '2', 'new_id' => 902, 'checksum' => null, 'created_at' => $now, 'updated_at' => $now],
            ['source' => 'v1', 'entity' => 'user', 'legacy_id' => '3', 'new_id' => 903, 'checksum' => null, 'created_at' => $now, 'updated_at' => $now],
            ['source' => 'v1', 'entity' => 'student', 'legacy_id' => '9', 'new_id' => 909, 'checksum' => null, 'created_at' => $now, 'updated_at' => $now],
        ]);
        foreach ([[1, 'MAT', 'Mathematics'], [2, 'PHY', 'Physics'], [3, 'MAT2', ' mathematics '], [4, 'UNU', 'Unused']] as [$id, $c, $n]) {
            LegacyFixture::insert('subjects', ['id' => $id, 'subject_code' => $c, 'subject_name' => $n]);
        }
        // [teacher, class, subject, year]: teacher 8 is in v1 but not imported, 22 is not even in v1 users.
        $rows = [[2, 1, 1, '2026-27'], [2, 3, 1, '2026-27'], [3, 1, 1, null], [8, 1, 2, 'ALL'], [8, 1, 2, '2025/26'], [22, 3, 2, '2030/31'], [2, 1, 1, ''], [8, 3, 2, 'all ']];
        foreach ($rows as $i => [$t, $c, $s, $y]) {
            LegacyFixture::insert('teacher_assignments', ['id' => $i + 1, 'teacher_id' => $t, 'class_id' => $c, 'subject_id' => $s, 'academic_year' => $y]);
        }
        LegacyFixture::insert('homeroom_assignments', ['teacher_id' => 2, 'class_id' => 1]);
        LegacyFixture::insert('homeroom_assignments', ['teacher_id' => 3, 'class_id' => 2]);
        DB::connection('legacy')->table('classes')->where('id', 1)->update(['homeroom_teacher_id' => 3]);
        DB::connection('legacy')->table('classes')->where('id', 3)->update(['homeroom_teacher_id' => 5]);
        // Student 9 is in Year 12 (a_level) and imported; student 1 has a row for a class it is no longer in.
        foreach ([[1, 9, 2, 3], [2, 1, 2, 3], [3, 4, 2, 1]] as [$id, $st, $sub, $cl]) {
            LegacyFixture::insert('student_subject_assignments', ['id' => $id, 'student_id' => $st, 'subject_id' => $sub, 'class_id' => $cl]);
        }
        foreach ([[9, 2], [1, 2], [2, 1], [4, 1]] as [$st, $sub]) {
            LegacyFixture::insert('student_subjects', ['student_id' => $st, 'subject_id' => $sub]);
        }
    }

    public function test_v1_probe_counts_the_year_labels_and_separates_null_all_and_exact_rows(): void
    {
        $this->seedV1Teaching();

        [$code, $out] = $this->probe('v1');

        $this->assertSame(0, $code);
        $this->assertStringStartsWith('TARGET '.TargetGuard::connectedDatabase().'   MODE read-only   SOURCE v1', $out);
        $this->assertStringContainsString('assignments.rows_total 8', $out);
        $this->assertStringContainsString('assignments.year_NULL 1', $out);
        $this->assertStringContainsString('assignments.year_ALL 2', $out);
        $this->assertStringContainsString('assignments.year_EMPTY 1', $out);
        $this->assertStringContainsString('assignments.year_label "2026-27" rows 2 v1_year=yes current=yes v2_mapped=yes', $out);
        $this->assertStringContainsString('assignments.year_label "2025/26" rows 1 v1_year=yes current=no v2_mapped=no', $out);
        $this->assertStringContainsString('assignments.year_label "2030/31" rows 1 v1_year=no current=no v2_mapped=no', $out);
        $this->assertStringContainsString('assignments.year_label_not_resolvable_rows 2', $out);
        $this->assertStringContainsString('assignments.past_year_rows 1', $out);
        $this->assertStringContainsString('assignments.superset_rows (current label + NULL + ALL) 5', $out);
    }

    public function test_v1_probe_lists_teachers_with_rows_who_were_not_imported_by_legacy_id(): void
    {
        $this->seedV1Teaching();

        [, $out] = $this->probe('v1');

        $this->assertStringContainsString('teachers.referenced 5', $out);
        $this->assertStringContainsString('teachers.not_imported 3', $out);
        $this->assertStringContainsString('teachers.not_imported_assignment_rows 4', $out);
        $this->assertStringContainsString('teacher_not_imported user:8 assignments=3 homeroom_rows=0 cache_pointers=0 in_v1_users=yes v1role=subject_teacher active=yes email_ok=yes alias_candidates=0', $out);
        $this->assertStringContainsString('teacher_not_imported user:22 assignments=1 homeroom_rows=0 cache_pointers=0 in_v1_users=no v1role=- active=- email_ok=no alias_candidates=0', $out);
        $this->assertStringContainsString('teacher_not_imported user:5 assignments=0 homeroom_rows=0 cache_pointers=1 in_v1_users=yes v1role=deputy_lower_secondary', $out);
        $this->assertStringNotContainsString('user:2 assignments', $out);
    }

    public function test_v1_probe_warns_when_the_staff_step_has_not_run(): void
    {
        $this->seedV1Teaching();
        DB::table('legacy_id_map')->where('entity', 'user')->delete();

        [, $out] = $this->probe('v1');

        $this->assertStringContainsString('user_map_rows 0 WARNING', $out);
    }

    public function test_v1_probe_reports_homeroom_conflicts_and_a_stale_cache_without_picking_one(): void
    {
        $this->seedV1Teaching();

        [, $out] = $this->probe('v1');

        $this->assertStringContainsString('homeroom.rows 3', $out);
        $this->assertStringContainsString('homeroom.classes_with_2plus_teachers 1 class ids: 1', $out);
        $this->assertStringContainsString('homeroom.teachers_with_2plus_classes 1 user ids: 3', $out);
        $this->assertStringContainsString('homeroom.classes_without_homeroom 2 class ids: 3,4', $out);
        $this->assertStringContainsString('homeroom.cache_vs_rows_disagree 3', $out);
        $this->assertStringContainsString('homeroom.cache_set_but_2plus_rows 1 class ids: 1', $out);
        $this->assertStringContainsString('homeroom.cache_set_but_no_rows 1 class ids: 3', $out);
        $this->assertStringContainsString('homeroom.cache_null_but_one_row 1 class ids: 2', $out);
    }

    public function test_v1_probe_counts_subjects_by_number_of_sections_and_the_optional_rows(): void
    {
        $this->seedV1Teaching();

        [, $out] = $this->probe('v1');

        $this->assertStringContainsString('subjects.total 4', $out);
        $this->assertStringContainsString('subjects.name_duplicates_ignoring_case 1', $out);
        // Mathematics: Year 7A (lower_secondary) and Year 12 (a_level). Physics: Year 7A, Year 12. Mathematics copy and Unused: none.
        $this->assertStringContainsString('subjects.with_0_sections 2', $out);
        $this->assertStringContainsString('subjects.with_2_sections 2', $out);
        $this->assertStringContainsString('subjects.in_section a_level 2', $out);
        $this->assertStringContainsString('optional.rich_rows 3 students 3', $out);
        $this->assertStringContainsString('optional.legacy_rows 4 students 4', $out);
        $this->assertStringContainsString('optional.students_legacy_only 1', $out);
        $this->assertStringContainsString('optional.rich_rows_in_non_elective_class 1', $out);
        $this->assertStringContainsString('optional.rich_rows_stale_class', $out);
        $this->assertStringContainsString('optional.rich_students_not_imported 2', $out);
        $this->assertStringContainsString('optional.legacy_only_students_not_imported 1', $out);
    }

    public function test_probe_never_prints_a_name_or_an_email(): void
    {
        $this->seedV1Teaching();

        [, $out] = $this->probe('v1');

        foreach (array_merge(self::SECRET, LegacyFixture::PII) as $secret) {
            $this->assertStringNotContainsString($secret, $out);
        }
    }

    public function test_probe_writes_nothing_to_the_target_the_legacy_copy_or_the_review_folder(): void
    {
        $this->seedV1Teaching();
        $tables = ['users', 'students', 'subjects', 'teacher_assignments', 'class_staff', 'student_subjects', 'student_enrollments', 'guardians', 'classes', 'legacy_id_map', 'audit_events', 'model_has_roles', 'user_sections'];
        $snap = fn () => array_map(fn ($t) => DB::table($t)->count().':'.md5(json_encode(DB::table($t)->get())), array_combine($tables, $tables));
        $legacy = fn () => array_map(fn ($t) => md5(json_encode(DB::connection('legacy')->table($t)->get())), array_combine(LegacyFixture::TABLES, LegacyFixture::TABLES));
        $before = [$snap(), $legacy()];

        $this->probe('v1');
        $this->probe('v1');
        LegacyFixture::workbook($this->xlsx);
        $this->probe('primary', ['--file' => $this->xlsx]);

        $this->assertSame($before, [$snap(), $legacy()]);
        $this->assertDirectoryDoesNotExist($this->reviewDir);
    }

    public function test_probe_refuses_without_a_matching_confirm_target_and_for_denied_databases(): void
    {
        $out = new BufferedOutput;
        $this->assertSame(1, Artisan::call('legacy:probe', ['--source' => 'v1'], $out));
        $this->assertStringContainsString('REFUSED CONFIRM_TARGET_MISSING', $out->fetch());
        $this->assertSame(1, Artisan::call('legacy:probe', ['--source' => 'v1', '--confirm-target' => 'amis_v2_real'], $out));
        $this->assertStringContainsString('REFUSED CONFIRM_TARGET_MISMATCH', $out->fetch());

        // A parallel run connects to amis_v2_test_<n>, so the database in use joins the real list.
        config(['legacy.denied_targets' => [...TargetGuard::DENIED, strtolower(TargetGuard::connectedDatabase())]]);
        [$code, $text] = $this->probe('v1');
        $this->assertSame(1, $code);
        $this->assertStringContainsString('REFUSED TARGET_NOT_ALLOWED', $text);
        $this->assertStringNotContainsString('assignments.', $text);
    }

    public function test_probe_refuses_an_unknown_source_and_a_missing_file(): void
    {
        [$code, $out] = $this->probe('everything');
        $this->assertSame(1, $code);
        $this->assertStringContainsString('REFUSED SOURCE_MISSING_OR_UNKNOWN', $out);

        [$code, $out] = $this->probe('primary');
        $this->assertSame(1, $code);
        $this->assertStringContainsString('REFUSED FILE_MISSING', $out);
    }

    public function test_an_error_prints_the_class_only_never_the_message(): void
    {
        $this->seedV1Teaching();
        LegacyFixture::schemaChanged();
        DB::connection('legacy')->getSchemaBuilder()->drop('classes');
        LegacyFixture::insert('students', ['id' => 5000, 'admission_no' => 'X', 'full_name' => 'Secret Person', 'class_id' => 1]);
        DB::connection('legacy')->statement('DROP TABLE lg_teacher_assignments');
        DB::connection('legacy')->statement('CREATE TABLE lg_teacher_assignments (id int)');

        [$code, $out] = $this->probe('v1');

        $this->assertSame(1, $code);
        $this->assertStringContainsString('ERROR ', $out);
        $this->assertStringNotContainsString('Secret Person', $out);
        $this->assertStringNotContainsString('lg_teacher_assignments', $out);
    }

    /** @return array<string, list<list<string>>> */
    private function primaryTabs(): array
    {
        $tabs = LegacyFixture::primaryTabs();
        $tabs['Subjects'] = [['SubjectName', 'Track', 'SubjectType', 'IsActive', 'Category'],
            ['Mathematics', 'Numeric', 'Academic', 'TRUE', 'Core'],
            ['ICT', 'Numeric', 'Academic', 'TRUE', 'Core'],
            ['Music', 'Numeric', 'Academic', 'TRUE', ''],
            ['Art', 'Numeric', 'CPA', 'TRUE', ''],
            ['Zzyzx Studies', 'Weird Track', 'Skill', 'FALSE', 'Extra'],
            ['mathematics ', 'Numeric', 'Academic', 'TRUE', '']];
        $tabs['Staff'] = [['SchoolEmail', 'FullName', 'IsAdmin', 'IsHomeroom', 'HomeroomClass', 'AssistantClass', 'IsCPA', 'Active'],
            ['alice@school.test', 'Ms. Alice Teacher', 'FALSE', 'TRUE', 'Year 1A', '', 'FALSE', 'TRUE'],
            ['bob@school.test', 'Bob Two', 'FALSE', 'TRUE', 'Year 1A', 'Year 2A', 'FALSE', 'TRUE'],
            ['cat@school.test', 'Cat Three', 'FALSE', 'FALSE', '', 'Year 1A, Year 2A', 'FALSE', 'TRUE']];
        $tabs['Classes'] = [['ClassName', 'Track', 'HomeroomTeacher', 'HomeroomEmail', 'Active'],
            ['Year 1A', 'Numeric', 'Alice', 'alice@school.test', 'TRUE'], ['Year 2A', 'Numeric', '', '', 'TRUE'], ['Year 9Z', 'Numeric', '', 'ghost@school.test', 'TRUE']];
        $tabs['Staff_Subjects'] = [['TeacherEmail', 'SubjectName', 'ClassName'],
            [' Alice@School.test ', 'Mathematics', 'Year 1A'],
            ['ghost@school.test', 'Mathematics', 'Year 2A'],
            ['alice@school.test', 'Music', 'Year 1A, Year 2A'],
            ['alice@school.test', 'Zzyzx Studies', 'Pa Alpha'],
            ['bob@school.test', 'ICT', '7'],
            ['', 'Mathematics', '']];
        $tabs['Config'] = [['Key', 'Value'], ['CurrentTerm', 'Term 1'], ['AcademicYear', '2026-2027'], ['AssessmentPeriod', 'Endterm']];

        return $tabs;
    }

    public function test_primary_probe_counts_pairs_unseeded_names_staff_and_class_cells_by_shape(): void
    {
        $primary = Section::where('code', 'primary')->firstOrFail();
        foreach ([['Mathematics', 'Academic'], ['Computing', 'Academic'], ['Music', 'CPA']] as [$n, $t]) {
            Subject::create(['section_id' => $primary->id, 'name' => $n, 'subject_type' => $t, 'is_optional' => false, 'is_active' => true]);
        }
        LegacyFixture::workbook($this->xlsx, $this->primaryTabs());

        [$code, $out] = $this->probe('primary', ['--file' => $this->xlsx]);

        $this->assertSame(0, $code);
        $this->assertStringContainsString('subjects.header_Category yes', $out);
        $this->assertStringContainsString('v2.primary_subjects_seeded 3 music=yes art=no pe=no', $out);
        $this->assertStringContainsString('subjects.pair Track="Numeric" SubjectType="Academic" IsActive=TRUE rows 4', $out);
        $this->assertStringContainsString('subjects.pair Track="Numeric" SubjectType="CPA" IsActive=TRUE rows 1', $out);
        $this->assertStringContainsString('subjects.pair Track="Weird Track" SubjectType="Skill" IsActive=other rows 1', $out);
        $this->assertStringContainsString('subjects.category "Core" 2', $out);
        // Art and Zzyzx Studies are not seeded; ICT counts as Computing; "mathematics " matches Mathematics.
        $this->assertStringContainsString('subjects.names_not_matching_a_seeded_subject (ICT counts as Computing) 2', $out);
        $this->assertStringContainsString('subjects.not_seeded shape:aaa 1', $out);
        $this->assertStringContainsString('subjects.not_seeded shape:aaaaa_aaaaaaa 1', $out);
        $this->assertStringContainsString('subjects.duplicate_names_in_tab 1', $out);
        $this->assertStringContainsString('subjects.cpa_named_with_non_CPA_type (the step would stop) 1', $out);

        $this->assertStringContainsString('staff_subjects.rows 6 distinct_teacher_emails 3', $out);
        $this->assertStringContainsString('staff_subjects.rows_with_empty_email 1', $out);
        $this->assertStringContainsString('staff_subjects.teacher_emails_not_in_Staff_tab distinct 1 rows 1', $out);
        $this->assertStringContainsString('ClassName empty 1  with_separator_or_several_classes 1  not_resolving_to_a_v2_class 2', $out);
        $this->assertStringContainsString('staff_subjects.ClassName_unresolved_shape aa_aaaaa 1', $out);
        $this->assertStringContainsString('staff_subjects.ClassName_unresolved_shape d 1', $out);

        $this->assertStringContainsString('staff.classes_with_2plus_HomeroomClass_staff 1', $out);
        $this->assertStringContainsString('staff.AssistantClass filled 2  not_resolving 0  with_separator_or_several_classes 1', $out);
        $this->assertStringContainsString('email_not_in_Staff 1', $out);
        $this->assertStringContainsString('classes.without_HomeroomEmail 1 (class names): Year 2A', $out);
        $this->assertStringContainsString('config.keys CurrentTerm, AcademicYear, AssessmentPeriod', $out);
        $this->assertStringNotContainsString('Endterm', $out);
    }

    public function test_primary_probe_never_prints_a_name_an_email_or_a_free_text_cell(): void
    {
        LegacyFixture::workbook($this->xlsx, $this->primaryTabs());

        [, $out] = $this->probe('primary', ['--file' => $this->xlsx]);

        foreach (array_merge(self::SECRET, LegacyFixture::PII, ['Zzyzx Studies', 'bob@school.test', 'Cat Three', '@']) as $secret) {
            $this->assertStringNotContainsString($secret, $out);
        }
    }

    public function test_a_column_with_many_distinct_values_is_printed_as_shapes_not_values(): void
    {
        $rows = [['SubjectName', 'Track', 'SubjectType', 'IsActive']];
        foreach (range(1, 13) as $i) {
            $rows[] = ["Subject{$i}", 'Person Number'.$i, 'Numeric', 'TRUE'];
        }
        $tabs = LegacyFixture::primaryTabs();
        $tabs['Subjects'] = $rows;
        LegacyFixture::workbook($this->xlsx, $tabs);

        [, $out] = $this->probe('primary', ['--file' => $this->xlsx]);

        $this->assertStringNotContainsString('Person Number', $out);
        $this->assertStringContainsString('Track=shape:aaaaaa_aaaaaadd SubjectType="Numeric"', $out);
    }
}
