<?php

namespace Tests\Feature\Legacy;

use App\Models\User;
use App\Modules\Core\Actions\AssignClassStaffAction;
use App\Modules\Core\Actions\AssignStudentSubjectAction;
use App\Modules\Core\Actions\AssignTeacherAction;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\ClassStaff;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\StudentSubject;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\TeacherAssignment;
use App\Modules\Legacy\Support\TargetGuard;
use Illuminate\Support\Facades\DB;
use Tests\Support\LegacyFixture;

/** [13b] what every teaching step must keep: same rows as the app's own Actions, no writes to the source, no personal data, chunk-safe, bounded. */
class TeachingSafetyTest extends TeachingTestCase
{
    private function fullImport(): void
    {
        $this->assignments([[3, 5, 2, null], [3, 5, 6, null], [4, 5, 2, null], [3, 1, 1, null], [8, 4, 1, null]]);
        LegacyFixture::insert('homeroom_assignments', ['teacher_id' => 8, 'class_id' => 4]);
        LegacyFixture::insert('student_subject_assignments', ['id' => 1, 'student_id' => 10, 'subject_id' => 2, 'class_id' => 5, 'assigned_at' => '2026-09-01 08:00:00']);
        $this->teachingFoundation();
        $this->v1('subjects');
        $this->applyStep('subjects', 'v1-subjects-review.csv', ['opt-igcse-physics' => 'yes', 'OPT' => 'no', 'VARIANT' => 'keep']);
        $this->v1('assignments');
        $this->applyStep('assignments', 'v1-assignments-review.csv', ['YEARALL' => 'yes', 'ALIAS' => 'no']);
        $this->v1('homeroom', true);
        $this->v1('optional', true);
        $this->v1('sections', true);
    }

    /** @return array<string, list<string>> */
    private function sets(): array
    {
        return [
            'assignments' => TeacherAssignment::all()->map(fn ($a) => "{$a->user_id}|{$a->class_id}|{$a->subject_id}|{$a->academic_year_id}")->sort()->values()->all(),
            'staff' => ClassStaff::all()->map(fn ($a) => "{$a->class_id}|{$a->user_id}|{$a->role}")->sort()->values()->all(),
            'optional' => StudentSubject::all()->map(fn ($a) => "{$a->student_id}|{$a->subject_id}|{$a->class_id}|{$a->academic_year_id}")->sort()->values()->all(),
        ];
    }

    public function test_the_imported_rows_are_the_rows_the_apps_own_actions_make(): void
    {
        $this->fullImport();
        $imported = $this->sets();
        $this->assertNotEmpty($imported['assignments']);
        $this->assertNotEmpty($imported['staff']);
        $this->assertNotEmpty($imported['optional']);
        TeacherAssignment::query()->delete();
        ClassStaff::query()->delete();
        StudentSubject::query()->delete();
        User::query()->update(['is_active' => true]);
        $year = AcademicYear::where('is_current', true)->firstOrFail();

        foreach ($imported['assignments'] as $row) {
            [$u, $c, $s] = array_map('intval', explode('|', $row));
            (new AssignTeacherAction)->execute($this->actor, User::findOrFail($u), SchoolClass::findOrFail($c), Subject::findOrFail($s), $year);
        }
        foreach ($imported['staff'] as $row) {
            [$c, $u, $role] = explode('|', $row);
            (new AssignClassStaffAction)->execute($this->actor, SchoolClass::findOrFail((int) $c), User::findOrFail((int) $u), $role);
        }
        foreach ($imported['optional'] as $row) {
            [$st, $s, $c] = array_map('intval', explode('|', $row));
            (new AssignStudentSubjectAction)->execute($this->actor, Student::findOrFail($st), Subject::findOrFail($s), SchoolClass::findOrFail($c), $year);
        }

        $this->assertSame($imported, $this->sets());
    }

    public function test_the_source_is_never_written_and_nothing_personal_is_printed(): void
    {
        $this->assignments([[3, 5, 2, null], [9, 1, 6, null]]);
        $this->teachingFoundation();
        $legacy = fn () => array_map(fn ($t) => md5(json_encode(DB::connection('legacy')->table($t)->get())), ['users', 'students', 'subjects', 'teacher_assignments', 'classes', 'homeroom_assignments']);
        $before = $legacy();
        $outputs = [];
        foreach (['subjects', 'assignments', 'homeroom', 'optional', 'sections', 'termlinks'] as $step) {
            $outputs[] = $this->v1($step)[1];
        }
        $outputs[] = $this->applyStep('subjects', 'v1-subjects-review.csv', ['OPT' => 'no', 'VARIANT' => 'keep'])[1];
        $this->assertSame($before, $legacy(), 'the source tables are untouched');
        LegacyFixture::schemaChanged();
        DB::connection('legacy')->getSchemaBuilder()->drop('teacher_assignments');
        $outputs[] = $this->v1('assignments')[1];
        $forced = end($outputs);

        $this->assertStringContainsString('ERROR', $forced);
        foreach ($outputs as $out) {
            foreach (['Kay Tenth', 'Roy Tenth', 'Ivy Tenth', 'Malkia', '@school.test', 'ADM010', '2009-01-02'] as $secret) {
                $this->assertStringNotContainsString($secret, $out);
            }
        }
    }

    public function test_a_denied_target_a_missing_confirmation_and_a_weak_actor_are_refused_by_every_new_step(): void
    {
        $this->teachingFoundation();
        $weakEmail = User::factory()->create()->email;
        $before = $this->full();
        foreach (['subjects', 'assignments', 'homeroom', 'optional', 'sections', 'termlinks'] as $step) {
            [$code, $out] = $this->v1($step, true, ['--confirm-target' => 'wrong_db']);
            $this->assertSame(1, $code, $step);
            $this->assertStringContainsString('REFUSED', $out);
            [, $weak] = $this->v1($step, true, ['--actor' => $weakEmail]);
            $this->assertStringContainsString('REFUSED', $weak);
        }
        config(['legacy.denied_targets' => [TargetGuard::connectedDatabase()]]);
        [, $denied] = $this->v1('subjects', true);
        $this->assertStringContainsString('REFUSED', $denied);
        $this->assertSame($before, $this->full());
    }

    private function manyAssignments(int $n, int $from = 1): void
    {
        $subjects = [];
        $rows = [];
        for ($i = $from; $i <= $n; $i++) {
            $subjects[] = ['id' => 100 + $i, 'subject_code' => "C{$i}", 'subject_name' => 'Zq'.substr(md5("subject{$i}"), 0, 12)];
            $rows[] = ['id' => 1000 + $i, 'teacher_id' => 3, 'class_id' => 1, 'subject_id' => 100 + $i, 'academic_year' => null];
        }
        foreach (array_chunk($subjects, 500) as $c) {
            DB::connection('legacy')->table('subjects')->insert($c);
        }
        foreach (array_chunk($rows, 500) as $c) {
            DB::connection('legacy')->table('teacher_assignments')->insert($c);
        }
    }

    private function queries(callable $run): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $run();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    }

    private function applyAssignments(int $chunk): int
    {
        $this->v1('subjects', true, ['--chunk' => $chunk]);
        $this->v1('assignments');
        $sign = ['--sign-off' => $this->sign('v1-assignments-review.csv', ['YEARALL' => 'yes', 'ALIAS' => 'no']), '--chunk' => $chunk];

        return $this->queries(fn () => $this->v1('assignments', true, $sign));
    }

    public function test_queries_grow_with_the_number_of_chunks_not_the_number_of_rows(): void
    {
        $this->manyAssignments(20);
        $this->teachingFoundation();
        $small = $this->applyAssignments(200);
        $this->assertSame(20, TeacherAssignment::count());

        $this->manyAssignments(1000, 21);
        $large = $this->applyAssignments(200);

        $this->assertSame(1000, TeacherAssignment::count());
        // 980 new rows are 5 chunks; every chunk costs a fixed number of queries, whatever its rows.
        $this->assertLessThanOrEqual($small + 4 * 12, $large, "queries: {$small} for 20 rows, {$large} for 1000 rows");
    }

    public function test_chunk_size_changes_the_number_of_audit_events_but_not_the_rows(): void
    {
        $this->manyAssignments(12);
        $this->teachingFoundation();
        $this->v1('subjects', true);
        $this->v1('assignments');
        $sign = $this->sign('v1-assignments-review.csv', ['YEARALL' => 'yes', 'ALIAS' => 'no']);

        $this->v1('assignments', true, ['--sign-off' => $sign, '--chunk' => 5]);

        $this->assertSame(12, TeacherAssignment::count());
        $this->assertSame(3, DB::table('audit_events')->where('action', 'legacy.assignments_imported')->count(), '12 rows in chunks of 5 = 3 audit events');
    }

    public function test_a_crash_after_the_first_chunk_resumes_to_the_same_rows_as_a_clean_run(): void
    {
        $this->manyAssignments(12);
        $this->teachingFoundation();
        $this->v1('subjects', true);
        $this->v1('assignments');
        $sign = ['--sign-off' => $this->sign('v1-assignments-review.csv', ['YEARALL' => 'yes', 'ALIAS' => 'no']), '--chunk' => 5];
        $n = 0;
        DB::listen(function ($q) use (&$n): void {
            if (str_starts_with($q->sql, 'insert into `teacher_assignments`') && ++$n === 2) {
                throw new \RuntimeException('simulated crash');
            }
        });

        [$code, $out] = $this->v1('assignments', true, $sign);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('ERROR RuntimeException', $out);
        $this->assertSame(5, TeacherAssignment::count(), 'the first chunk stays, the second rolled back whole');
        $this->assertSame(5, DB::table('legacy_id_map')->where('entity', 'teacher_assignment')->count());

        $n = -1000;
        [$code2] = $this->v1('assignments', true, $sign);

        $this->assertSame(0, $code2);
        $this->assertSame(12, TeacherAssignment::count());
        $this->assertSame(12, DB::table('legacy_id_map')->where('entity', 'teacher_assignment')->count());
    }

    public function test_a_large_run_stays_inside_a_memory_ceiling(): void
    {
        $this->manyAssignments(1500);
        $this->teachingFoundation();
        $this->v1('subjects', true);
        $this->v1('assignments');
        $sign = ['--sign-off' => $this->sign('v1-assignments-review.csv', ['YEARALL' => 'yes', 'ALIAS' => 'no'])];
        gc_collect_cycles();
        $start = memory_get_usage(true);

        $this->v1('assignments', true, $sign);

        $this->assertSame(1500, TeacherAssignment::count());
        $this->assertLessThan(64 * 1024 * 1024, memory_get_peak_usage(true) - $start);
    }
}
