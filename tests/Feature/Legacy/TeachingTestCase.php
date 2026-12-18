<?php

namespace Tests\Feature\Legacy;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Support\LegacyFixture;

/** Synthetic v1 teaching data on top of the 13a fixture. Every name and email is fake. */
abstract class TeachingTestCase extends LegacyImportTestCase
{
    /**
     * Classes: 1 Year 7A and 4 Year 9 C (lower_secondary), 5 Year 10A (igcse), 3 Year 12 (a_level).
     * Users: 2 and 3 merge (3 keeps the account), 7 inactive, 8 plain teacher, 9 has no email, 10 has the actor's email.
     */
    protected function teachingFixture(): void
    {
        LegacyFixture::insert('classes', ['id' => 5, 'class_name' => 'Year 10A', 'stage_id' => 2]);
        LegacyFixture::insert('users', ['id' => 9, 'full_name' => 'Kay Tenth', 'email' => '', 'role' => 'subject_teacher', 'is_active' => 1]);
        LegacyFixture::insert('users', ['id' => 11, 'full_name' => 'Roy Tenth', 'email' => 'roy.tenth@school.test', 'role' => 'subject_teacher', 'is_active' => 1]);
        LegacyFixture::insert('users', ['id' => 10, 'full_name' => 'Admin Twin', 'email' => 'import.admin@school.test', 'role' => 'subject_teacher', 'is_active' => 1]);
        foreach ([[10, 'ADM010', 'Ivy Tenth', 5], [11, 'ADM011', 'Jon Tenth', 5]] as [$id, $adm, $name, $class]) {
            LegacyFixture::insert('students', ['id' => $id, 'admission_no' => $adm, 'full_name' => $name, 'class_id' => $class, 'dob' => '2009-01-02', 'gender' => 'F']);
            LegacyFixture::insert('student_enrollments', ['id' => $id, 'student_id' => $id, 'academic_year_id' => 2, 'class_id' => $class, 'status' => 'Active']);
        }
        foreach ([[1, 'MAT', 'Mathematics'], [2, 'PHY', 'Physics'], [3, 'PHY2', ' PHYSICS '], [4, 'UNU', 'Unused'], [5, 'MTH', 'Mathematic'], [6, 'ART', 'Art']] as [$id, $code, $name]) {
            LegacyFixture::insert('subjects', ['id' => $id, 'subject_code' => $code, 'subject_name' => $name]);
        }
    }

    /** @param  list<array{0: int, 1: int, 2: int, 3: ?string}>  $rows  teacher, class, subject, year */
    protected function assignments(array $rows): void
    {
        $id = (int) DB::connection('legacy')->table('teacher_assignments')->max('id');
        foreach ($rows as [$t, $c, $s, $y]) {
            LegacyFixture::insert('teacher_assignments', ['id' => ++$id, 'teacher_id' => $t, 'class_id' => $c, 'subject_id' => $s, 'academic_year' => $y]);
        }
    }

    /** structure, terms, staff and students: what 13b builds on. */
    protected function teachingFoundation(): void
    {
        $this->teachingFixture();
        $this->v1Foundation();
        $this->v1('staff', true, ['--sign-off' => $this->signedStaffFile(['MERGE' => 'yes'])]);
        $this->v1('students', true);
    }

    /** Signs the review file when the dry run wrote one (it writes none when there is nothing to decide), then applies. */
    protected function applyStep(string $step, string $file, array $decisions = []): array
    {
        $args = is_file($this->reviewDir.'/'.$file) ? ['--sign-off' => $this->sign($file, $decisions)] : [];

        return $this->v1($step, true, $args);
    }

    protected function userId(string $email): int
    {
        return (int) User::where('email', $email)->firstOrFail()->id;
    }

    /** @return array<string, string> table => row count and content hash (timestamps included) */
    protected function full(): array
    {
        $out = [];
        foreach (['users', 'students', 'student_enrollments', 'guardians', 'guardian_student', 'subjects', 'teacher_assignments', 'class_staff', 'student_subjects', 'user_sections', 'model_has_roles', 'legacy_id_map'] as $t) {
            $rows = DB::table($t)->get()->map(fn ($r) => (array) $r)->all();
            $out[$t] = count($rows).':'.md5(json_encode($rows));
        }

        return $out;
    }
}
