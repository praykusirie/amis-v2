<?php

namespace Tests\Feature\Legacy;

use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\TeacherAssignment;
use Database\Seeders\AssessmentSchemeSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\LegacyFixture;

/** [13b B1, B2] primary subjects and Staff_Subjects. */
class PrimaryTeachingTest extends TeachingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AssessmentSchemeSeeder::class);
    }

    private function book(array $subjects = [], array $staffSubjects = []): void
    {
        $tabs = LegacyFixture::primaryTabs();
        $tabs['Staff'] = [$tabs['Staff'][0],
            ['alice@school.test', 'Ms. Alice Teacher', 'FALSE', 'TRUE', 'Year 1A', '', 'FALSE', 'TRUE'],
            ['cpa@school.test', 'Cpa Coach', 'FALSE', 'FALSE', '', '', 'TRUE', 'TRUE']];
        $tabs['Subjects'] = [['SubjectName', 'Track', 'SubjectType', 'IsActive'], ...$subjects];
        $tabs['Staff_Subjects'] = [['TeacherEmail', 'SubjectName', 'ClassName'], ...$staffSubjects];
        LegacyFixture::workbook($this->xlsx, $tabs);
        $this->v1Foundation();
        $this->v1('students', true);
        $this->primary('structure', true);
        $this->primary('staff', true);
    }

    public function test_competency_rows_are_skipped_by_track_ict_is_computing_and_an_unknown_pair_is_held(): void
    {
        $this->book([
            ['Mathematics', 'Numeric', 'Academic', 'TRUE'], ['ICT', 'Numeric', 'Academic', 'TRUE'], ['Music', 'Numeric', 'CPA', 'TRUE'],
            ['Counting', 'Skill-3', 'Competency', 'TRUE'], ['Naming', 'Skill-3', 'Competency', 'TRUE'], ['Reading', 'Skill-4', 'Competency', 'TRUE'],
            ['Odd', 'Weird', 'Academic', 'TRUE'],
        ]);
        $subjects = Subject::count();

        [, $out] = $this->primary('subjects', true);

        $this->assertStringContainsString('SKIP_COMPETENCY 3', $out);
        $this->assertStringContainsString('competency_by_track: Skill-3 2  Skill-4 1', $out);
        $this->assertStringContainsString('HOLD_UNKNOWN_PAIR 1', $out);
        $this->assertStringContainsString('primary subjects matched 3 skipped 3', $out);
        $this->assertSame($subjects, Subject::count(), 'nothing is created; the seeded subjects are matched');
        $this->assertSame(Subject::where('name', 'Computing')->value('id'), (int) DB::table('legacy_id_map')->where('source', 'primary')->where('entity', 'subject')->where('legacy_id', 'computing')->value('new_id'));
        $this->assertStringNotContainsString('Counting', $out);
    }

    public function test_a_numeric_subject_with_a_cpa_name_stops_the_step(): void
    {
        $this->book([['Music', 'Numeric', 'Academic', 'TRUE']]);

        [$code, $out] = $this->primary('subjects', true);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('REFUSED CPA_NAME_WRONG_TYPE', $out);
        $this->assertSame(0, DB::table('legacy_id_map')->where('source', 'primary')->where('entity', 'subject')->count());
    }

    public function test_staff_subjects_rows_become_assignments_and_each_hold_has_its_code(): void
    {
        $this->book([['Mathematics', 'Numeric', 'Academic', 'TRUE'], ['Music', 'Numeric', 'CPA', 'TRUE']], [
            ['alice@school.test', 'Mathematics', 'Year 1A'], ['alice@school.test', 'ICT', 'Year 1A'], ['cpa@school.test', 'Music', 'Year 1A'],
            ['ghost@school.test', 'Mathematics', 'Year 1A'], ['alice@school.test', 'Mathematics', 'Year 1A, Year 2A'], ['alice@school.test', 'Mathematics', ''],
            ['alice@school.test', 'Mathematics', 'Nursery'], ['alice@school.test', 'Mathematics', 'Yeer 9Z'], ['alice@school.test', 'Mathematics', 'Year 1A'],
        ]);
        $this->primary('subjects', true);
        $before = $this->full();

        [, $dry] = $this->primary('assignments');
        $this->assertSame($before, $this->full());
        $this->assertStringContainsString('TEACHER_NOT_IN_STAFF 1', $dry);
        $this->assertStringContainsString('CLASSNAME_MULTI 1', $dry);
        $this->assertStringContainsString('CLASSNAME_EMPTY 1', $dry);
        $this->assertStringContainsString('CLASS_UNMAPPED 1', $dry);
        $this->assertStringContainsString('SUBJECT_NOT_OFFERED 1', $dry);
        $this->assertStringContainsString('ASSIGNMENT_DUPLICATE 1', $dry);
        $this->assertStringContainsString('early years class Nursery assignment rows 0', $dry);
        $this->assertStringNotContainsString('ghost', $dry);

        $this->primary('assignments', true);
        $this->assertSame(2, TeacherAssignment::count(), 'Mathematics and ICT=Computing for Alice in Year 1A');

        $after = $this->full();
        Carbon::setTestNow('2026-12-21 10:00:00');
        [, $again] = $this->primary('assignments', true);
        $this->assertStringContainsString('ASSIGNMENT_UNCHANGED 3', $again);
        $this->assertSame($after, $this->full());
        Carbon::setTestNow();
    }
}
