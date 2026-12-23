<?php

namespace Tests\Support;

use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

/**
 * SYNTHETIC v1 and primary data for the legacy import tests. Every name, email and phone here is fake.
 * The v1 side is an in-memory SQLite "legacy" connection holding only the columns the importer reads.
 */
final class LegacyFixture
{
    /** Strings that must never appear in command output. */
    public const PII = [
        'Ann Mushi', 'Ben Kimaro', 'Cara Kimaro', 'Malkia Godwin', 'Dina Deputy', 'Sam Superadmin', 'Zed Alpha', 'Zoe Alpha',
        'kimaro.parent@example.test', 'sib@example.test', 'malkia@school.test', 'ms.malkia@school.test', '0712000001', '0755000009',
        'Alice Teacher', 'alice@school.test', 'Pa Alpha', 'Jose Ngowi',
    ];

    /** True once this process has built the lg_ tables and nothing has changed their shape since. */
    private static bool $built = false;

    /**
     * Points the legacy connection at the test database and leaves every lg_ table EMPTY.
     * The tables are built once per process; a test that changes their shape must call schemaChanged().
     */
    public static function connect(): void
    {
        // PHP here has no sqlite driver, so the v1 copy lives in the test database under a table prefix (no name clashes).
        config(['database.connections.legacy' => ['prefix' => 'lg_'] + config('database.connections.'.config('database.default'))]);
        DB::purge('legacy');
        if (self::$built) {
            try {
                self::empty();

                return;
            } catch (QueryException) {
                // A table is missing or changed behind our back: rebuild everything below.
            }
        }
        self::drop();
        $s = Schema::connection('legacy');
        $s->create('academic_stages', fn (Blueprint $t) => [$t->integer('id'), $t->string('stage_key'), $t->string('stage_name')]);
        $s->create('academic_years', fn (Blueprint $t) => [$t->integer('id'), $t->string('year_label'), $t->date('start_date'), $t->date('end_date'), $t->integer('is_current')->default(0)]);
        $s->create('terms', fn (Blueprint $t) => [$t->integer('id'), $t->integer('academic_year_id'), $t->string('term'), $t->date('start_date'), $t->date('end_date'), $t->string('status')->default('open'), $t->integer('results_released')->default(0), $t->integer('is_locked')->default(0), $t->dateTime('unlock_until')->nullable(), $t->integer('allow_edit')->default(0)]);
        $s->create('classes', fn (Blueprint $t) => [$t->integer('id'), $t->string('class_name'), $t->integer('stage_id'), $t->integer('homeroom_teacher_id')->nullable()]);
        $s->create('users', fn (Blueprint $t) => [$t->integer('id'), $t->string('full_name'), $t->string('email'), $t->string('role'), $t->integer('is_active')->default(1), $t->integer('can_download')->default(0), $t->integer('can_access_sms_center')->default(0), $t->integer('can_view_all_sms_audit')->default(0)]);
        $s->create('user_permissions', fn (Blueprint $t) => [$t->integer('user_id'), $t->string('perm')]);
        $s->create('homeroom_assignments', fn (Blueprint $t) => [$t->integer('teacher_id'), $t->integer('class_id')]);
        $s->create('students', fn (Blueprint $t) => [$t->integer('id'), $t->string('admission_no'), $t->text('full_name'), $t->integer('class_id'), $t->date('dob')->nullable(), $t->string('gender')->nullable(), $t->string('house')->nullable(), $t->string('parent_1_name')->nullable(), $t->string('parent_1_phone')->nullable(), $t->string('parent_1_whatsapp')->nullable(), $t->string('parent_1_email')->nullable()]);
        $s->create('student_enrollments', fn (Blueprint $t) => [$t->integer('id'), $t->integer('student_id'), $t->integer('academic_year_id'), $t->integer('class_id'), $t->string('status')]);
        $s->create('trash_items', fn (Blueprint $t) => [$t->integer('id'), $t->string('entity_type'), $t->string('entity_id'), $t->string('restore_state')->default('trashed')]);
        $s->create('parent_accounts', fn (Blueprint $t) => [$t->integer('id'), $t->string('full_name'), $t->string('email'), $t->string('phone')->nullable(), $t->string('whatsapp')->nullable(), $t->string('address')->nullable()]);
        $s->create('parent_student_relations', fn (Blueprint $t) => [$t->integer('id'), $t->integer('parent_id'), $t->integer('student_id'), $t->string('relation')->nullable(), $t->integer('is_primary')->default(0)]);
        $s->create('tbl_students', fn (Blueprint $t) => [$t->integer('id'), $t->integer('student_id')->nullable()]);
        $s->create('tbl_guardians', fn (Blueprint $t) => [$t->integer('id'), $t->integer('sis_student_id'), $t->string('relation')->nullable(), $t->string('full_name'), $t->string('phone')->nullable(), $t->string('whatsapp')->nullable(), $t->string('email')->nullable(), $t->integer('is_primary')->default(0), $t->string('address')->nullable()]);
        $s->create('subjects', fn (Blueprint $t) => [$t->integer('id'), $t->string('subject_code'), $t->string('subject_name')]);
        $s->create('teacher_assignments', fn (Blueprint $t) => [$t->integer('id'), $t->integer('teacher_id'), $t->integer('class_id'), $t->integer('subject_id'), $t->string('academic_year')->nullable()]);
        $s->create('student_subject_assignments', fn (Blueprint $t) => [$t->integer('id'), $t->integer('student_id'), $t->integer('subject_id'), $t->integer('class_id'), $t->integer('assigned_by')->nullable(), $t->dateTime('assigned_at')->nullable()]);
        $s->create('student_subjects', fn (Blueprint $t) => [$t->integer('student_id'), $t->integer('subject_id')]);
        $s->create('assessment_scores', fn (Blueprint $t) => [$t->integer('id'), $t->integer('student_id'), $t->integer('subject_id'), $t->string('academic_year'), $t->string('term'),
            $t->decimal('cl1', 5, 2)->nullable(), $t->decimal('cl2', 5, 2)->nullable(), $t->decimal('cl3', 5, 2)->nullable(), $t->decimal('midterm_score', 5, 2)->nullable(), $t->decimal('endterm_score', 5, 2)->nullable(),
            $t->decimal('classwork_weight', 5, 2)->nullable(), $t->decimal('midterm_weight', 5, 2)->nullable(), $t->decimal('endterm_weight', 5, 2)->nullable(), $t->decimal('final_percentage', 5, 2)->nullable(),
            $t->string('letter_grade', 5)->nullable(), $t->integer('academic_year_id')->nullable()]);
        $s->create('report_attendance', fn (Blueprint $t) => [$t->integer('student_id'), $t->string('academic_year'), $t->string('term'), $t->integer('days_of_school')->nullable(), $t->integer('days_absent')->nullable()]);
        $s->create('report_comments', fn (Blueprint $t) => [$t->integer('id'), $t->integer('student_id'), $t->string('academic_year'), $t->string('term')]);
        $s->create('examination_submissions', fn (Blueprint $t) => [$t->integer('id'), $t->integer('reviewed_by')->nullable()]);
        self::$built = true;
    }

    /** A test that drops or re-creates an lg_ table calls this, so the next connect() rebuilds all of them. */
    public static function schemaChanged(): void
    {
        self::$built = false;
    }

    private static function empty(): void
    {
        foreach (self::TABLES as $t) {
            DB::connection('legacy')->table($t)->delete();
        }
    }

    public const TABLES = ['academic_stages', 'academic_years', 'terms', 'classes', 'users', 'user_permissions', 'homeroom_assignments', 'students', 'student_enrollments', 'trash_items', 'parent_accounts', 'parent_student_relations', 'tbl_students', 'tbl_guardians', 'subjects', 'teacher_assignments', 'student_subject_assignments', 'student_subjects', 'examination_submissions', 'assessment_scores', 'report_attendance', 'report_comments'];

    public static function drop(): void
    {
        foreach (self::TABLES as $t) {
            Schema::connection('legacy')->dropIfExists($t);
        }
    }

    private static function t(string $table)
    {
        return DB::connection('legacy')->table($table);
    }

    public static function baseV1(): void
    {
        foreach ([[1, 'lower_secondary'], [2, 'igcse'], [3, 'a_level']] as [$id, $k]) {
            self::t('academic_stages')->insert(['id' => $id, 'stage_key' => $k, 'stage_name' => $k]);
        }
        // The label text is deliberately unlike v2's: the import must build "2025-2026" from the dates.
        self::t('academic_years')->insert([['id' => 1, 'year_label' => '2025/26', 'start_date' => '2025-08-01', 'end_date' => '2026-07-31', 'is_current' => 0],
            ['id' => 2, 'year_label' => '2026-27', 'start_date' => '2026-08-01', 'end_date' => '2027-07-31', 'is_current' => 1]]);
        foreach ([[1, 1, 'Term 1', '2025-08-01', '2025-12-15', 'open', 0], [2, 1, 'Term 2', '2026-01-04', '2026-03-31', 'open', 0], [3, 1, 'Term 3', '2026-04-11', '2026-07-31', 'open', 0],
            [4, 2, 'Term 1', '2026-08-01', '2026-12-15', 'open', 0], [5, 2, 'Term 2', '2027-01-04', '2027-03-31', 'closed', 1], [6, 2, 'Term 3', '2027-04-11', '2027-07-31', 'closed', 1]] as [$id, $y, $n, $s, $e, $st, $lock]) {
            self::t('terms')->insert(['id' => $id, 'academic_year_id' => $y, 'term' => $n, 'start_date' => $s, 'end_date' => $e, 'status' => $st, 'is_locked' => $lock, 'results_released' => $lock]);
        }
        foreach ([[1, 'Year 7A', 1], [2, 'Year 8 C', 1], [3, 'Year 12', 3], [4, 'Year 9 C', 1]] as [$id, $n, $st]) {
            self::t('classes')->insert(['id' => $id, 'class_name' => $n, 'stage_id' => $st]);
        }
        $u = [
            [1, 'Sam Superadmin', 'sam.super@school.test', 'super_admin'],
            [2, 'Malkia Godwin', 'malkia@school.test', 'subject_teacher'],
            [3, 'Ms. Malkia Godwin', 'ms.malkia@school.test', 'form_teacher'],
            [4, 'Hamisi Head', 'head@school.test', 'head_of_secondary'],
            [5, 'Dina Deputy', 'deputy@school.test', 'deputy_lower_secondary'],
            [6, 'Ola Officer', 'officer@school.test', 'admission_officer'],
            [7, 'Inna Inactive', 'inna@school.test', 'subject_teacher'],
            [8, 'Not Inprimary', 'notinprimary@school.test', 'subject_teacher'],
        ];
        foreach ($u as [$id, $n, $e, $r]) {
            self::t('users')->insert(['id' => $id, 'full_name' => $n, 'email' => $e, 'role' => $r, 'is_active' => $id === 7 ? 0 : 1, 'can_download' => $id === 4 ? 1 : 0]);
        }
        self::t('user_permissions')->insert([['user_id' => 5, 'perm' => 'trash.purge'], ['user_id' => 6, 'perm' => 'students.delete']]);
        self::t('homeroom_assignments')->insert(['teacher_id' => 3, 'class_id' => 1]);

        // [id, admission, name, class, dob, gender, enrolment status, parent name, phone, email]
        $s = [
            [1, 'ADM001', 'Ann Mushi', 1, '2012-03-04', 'F', 'Active', 'Rita Mushi', '0712000111', 'mushi.parent@example.test'],
            [2, 'ADM002', 'Ben Kimaro', 1, '2012-05-06', 'M', 'Active', 'Pam Kimaro', '0755000009', 'kimaro.parent@example.test'],
            [3, 'ADM003', 'Cara Kimaro', 2, '2011-01-02', 'F', 'Active', 'Pam Kimaro', '0755000009', 'kimaro.parent@example.test'],
            [4, 'ADM004', 'Dan Leaver', 1, '2012-01-01', 'M', 'Transferred', null, null, null],
            [5, 'ADM005', 'Eve Nodob', 1, null, 'F', 'Active', null, null, null],
            [6, 'ADM006', 'Mononym', 1, '2012-02-02', 'M', 'Active', null, null, null],
            [7, 'ADM007', 'Fay Trashed', 1, '2012-02-03', 'F', 'Active', null, null, null],
            [8, 'ADM008', 'JosÃ© Ngowi', 1, '2012-02-04', 'M', 'Active', null, null, null],
            [9, 'ADM009', 'Hal Twelve', 3, '2008-02-04', 'M', 'Active', null, null, null],
        ];
        foreach ($s as [$id, $adm, $n, $c, $dob, $g, $st, $pn, $pp, $pe]) {
            self::t('students')->insert(['id' => $id, 'admission_no' => $adm, 'full_name' => $n, 'class_id' => $c, 'dob' => $dob, 'gender' => $g, 'parent_1_name' => $pn, 'parent_1_phone' => $pp, 'parent_1_email' => $pe]);
            self::t('student_enrollments')->insert(['id' => $id, 'student_id' => $id, 'academic_year_id' => 2, 'class_id' => $id === 3 ? 4 : $c, 'status' => $st]);
        }
        self::t('trash_items')->insert(['id' => 1, 'entity_type' => 'student', 'entity_id' => '7', 'restore_state' => 'trashed']);
    }

    /** Valid filler students so the 5 percent skip rule is not hit. */
    public static function fillers(int $n, int $from = 1000): void
    {
        $rows = [];
        $enrol = [];
        for ($i = 0; $i < $n; $i++) {
            $id = $from + $i;
            $rows[] = ['id' => $id, 'admission_no' => "F{$id}", 'full_name' => 'F'.substr(md5("a{$id}"), 0, 8).' S'.substr(md5("b{$id}"), 0, 8), 'class_id' => 1, 'dob' => '2012-04-05', 'gender' => $i % 2 ? 'M' : 'F'];
            $enrol[] = ['id' => $id, 'student_id' => $id, 'academic_year_id' => 2, 'class_id' => 1, 'status' => 'Active'];
        }
        foreach (array_chunk($rows, 400) as $c) {
            self::t('students')->insert($c);
        }
        foreach (array_chunk($enrol, 400) as $c) {
            self::t('student_enrollments')->insert($c);
        }
    }

    public static function insert(string $table, array $row): void
    {
        self::t($table)->insert($row);
    }

    /** @param  array<string, list<list<string>>>  $tabs  tab name => rows (first row = headers) */
    public static function workbook(string $path, ?array $tabs = null): void
    {
        $tabs ??= self::primaryTabs();
        $w = new Writer;
        $w->openToFile($path);
        $first = true;
        foreach ($tabs as $name => $rows) {
            $first ? $w->getCurrentSheet()->setName($name) : $w->addNewSheetAndMakeItCurrent()->setName($name);
            $first = false;
            foreach ($rows as $r) {
                $w->addRow(Row::fromValues($r));
            }
        }
        $w->close();
    }

    /** @return array<string, list<list<string>>> */
    public static function primaryTabs(int $fillers = 30): array
    {
        $h = ['AdmissionNo', 'FirstName', 'LastName', 'DOB', 'Gender', 'Nationality', 'ParentEmail', 'Parent1FirstName', 'Parent1LastName', 'ParentPhone', 'Parent2FirstName', 'Parent2LastName', 'Parent2Phone', 'CurrentClass', 'Track', 'Status', 'Parent2Email'];
        $row = fn ($adm, $f, $l, $dob, $g, $email, $p1, $p1l, $ph, $cls, $st = 'Active') => [$adm, $f, $l, $dob, $g, 'Tanzanian', $email, $p1, $p1l, $ph, '', '', '', $cls, 'Numeric', $st, ''];
        $students = [$h,
            $row('AMISSTD00001', 'Zed', 'Alpha', '16/12/2017', 'M', 'sib@example.test', 'Pa', 'Alpha', '0712000001', 'Year 1A'),
            $row('AMISSTD00002', 'Zoe', 'Alpha', '01/02/2019', 'F', 'sib@example.test', 'Pa', 'Alpha', '0712000001', 'Year 1A'),
            $row('AMISSTD00003', 'Ann', 'Mushi Extra', '04/03/2012', 'F', '', '', '', '', 'Year 7A'),
            $row('AMISSTD00004', 'Ben', 'Kimaro', '06/05/2012', 'M', '', '', '', '', 'Year 7A'),
            $row('AMISSTD00005', 'Old', 'Child', '01/01/2016', 'M', '', '', '', '', 'Year 4B', 'Inactive'),
            $row('AMISSTD00006', '', 'Nameless', '01/01/2016', 'M', '', '', '', '', 'Year 1A'),
            $row('AMISSTD00007', 'Zed', 'Alpha', '16/12/2017', 'M', '', '', '', '', 'Year 1A'),
            $row('AMISSTD00008', 'Nia', 'Nursery', '14/12 /2017', 'F', '', '', '', '', 'Nursery'),
            $row('AMISSTD00009', 'Bad', 'Dateson', '31/02/2017', 'M', '', '', '', '', 'Year 1B'),
        ];
        for ($i = 0; $i < $fillers; $i++) {
            $students[] = $row("AMISSTD1{$i}", 'P'.substr(md5("f{$i}"), 0, 8), 'C'.substr(md5("l{$i}"), 0, 8), '05/04/2016', $i % 2 ? 'M' : 'F', '', '', '', '', 'Year 2A');
        }

        return [
            'Students' => $students,
            'Staff' => [['SchoolEmail', 'FullName', 'IsAdmin', 'IsHomeroom', 'HomeroomClass', 'AssistantClass', 'IsCPA', 'Active'],
                ['alice@school.test', 'Ms. Alice Teacher', 'FALSE', 'TRUE', 'Year 1A', '', 'FALSE', 'TRUE'],
                ['cpa@school.test', 'Cpa Coach', 'FALSE', 'FALSE', '', '', 'TRUE', 'TRUE'],
                ['boss@school.test', 'Bo Boss', 'TRUE', 'FALSE', '', '', 'FALSE', 'TRUE'],
                ['none@school.test', 'No Flags', 'FALSE', 'FALSE', '', '', 'FALSE', 'TRUE']],
            'Classes' => [['ClassName', 'Track', 'HomeroomTeacher', 'HomeroomEmail', 'Active'],
                ['Nursery', 'Skill-3', '', '', 'TRUE'], ['Junior', 'Numeric', '', '', 'TRUE'], ['Year 1A', 'Numeric', '', '', 'TRUE'], ['Year 2C', 'Numeric', '', '', 'TRUE']],
            'Subjects' => [['SubjectName', 'Track', 'SubjectType', 'IsActive'], ['Mathematics', 'Numeric', 'Academic', 'TRUE']],
            'Staff_Subjects' => [['TeacherEmail', 'SubjectName', 'ClassName'], ['cpa@school.test', 'Music', 'Year 1A']],
            'Config' => [['Key', 'Value'], ['CurrentTerm', 'Term 1'], ['AcademicYear', '2026-2027'], ['AdmissionCounter', '528']],
        ];
    }
}
