<?php

namespace Tests\Feature\Reporting;

use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\Enrollment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ReportsWorld;
use Tests\TestCase;

class OtherReportsTest extends TestCase
{
    use RefreshDatabase;
    use ReportsWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
    }

    public function test_assessment_absences_lists_only_absent_marks_of_the_chosen_class_and_term(): void
    {
        $term = $this->primaryTerm('midterm');
        $class = $this->classOf('Year 3');
        $other = $this->classOf('Year 4');
        $maths = $this->makeSubject('Mathematics', 'primary');
        $absent = $this->enrolStudent($class);
        $present = $this->enrolStudent($class);
        $elsewhere = $this->enrolStudent($other);
        $this->score($absent, $maths, 'midterm', 0, $term, 'Primary Numeric', 'absent');
        $this->score($present, $maths, 'midterm', 55, $term, 'Primary Numeric');
        $this->score($elsewhere, $maths, 'midterm', 0, $term, 'Primary Numeric', 'absent');

        $response = $this->actingAs($this->makeUser('admin'))->get($this->reportUrl('attendance', 'assessment-absences', $this->resultFilters($class->id, $term)))->assertOk();
        $rows = $this->props($response)['rows']['data'];

        $this->assertCount(1, $rows);
        $this->assertSame([$absent->admission_number, 'Mathematics', 'Mid-Term'], [$rows[0]['admission'], $rows[0]['subject'], $rows[0]['assessment']]);
        $this->assertStringContainsString('not daily attendance', implode(' ', $this->props($response)['meta']['notes']));
    }

    public function test_assessment_absences_for_a_subject_teacher_hold_only_their_subjects(): void
    {
        $term = $this->primaryTerm('midterm');
        $class = $this->classOf('Year 3');
        $maths = $this->makeSubject('Mathematics', 'primary');
        $english = $this->makeSubject('English', 'primary');
        $student = $this->enrolStudent($class);
        $this->score($student, $maths, 'midterm', 0, $term, 'Primary Numeric', 'absent');
        $this->score($student, $english, 'midterm', 0, $term, 'Primary Numeric', 'absent');
        $teacher = $this->makeUser('subject_teacher', 'primary');
        $this->assignTeacher($teacher, $class, $maths);

        $rows = $this->props($this->actingAs($teacher)->get($this->reportUrl('attendance', 'assessment-absences', $this->resultFilters($class->id, $term))))['rows']['data'];

        $this->assertSame(['Mathematics'], array_column($rows, 'subject'));
    }

    public function test_the_student_list_uses_the_years_enrolments_filters_and_hides_personal_columns_by_default(): void
    {
        $y8 = $this->classOf('Year 8');
        $y10 = $this->classOf('Year 10');
        $girl = $this->enrolStudent($y8);
        $girl->update(['gender' => 'F', 'first_name' => 'Zola', 'last_name' => 'Alpha']);
        $boy = $this->enrolStudent($y10);
        $boy->update(['gender' => 'M', 'status' => 'left']);
        $old = AcademicYear::factory()->create(['is_current' => false]);
        $archived = $this->enrolStudent($y8, 'promoted', $old);
        $admin = $this->makeUser('admin');

        $props = $this->props($this->actingAs($admin)->get('/reports/students/student-list'));
        $this->assertSame(2, $props['rows']['total']);
        $visible = collect($props['columns'])->where('visible', true)->pluck('key')->all();
        $this->assertSame(['admission', 'student', 'class', 'section', 'gender', 'status'], $visible);
        $this->assertArrayNotHasKey('date_of_birth', $props['rows']['data'][0]);

        $filter = fn (array $q) => array_column($this->props($this->actingAs($admin)->get('/reports/students/student-list?'.http_build_query($q)))['rows']['data'], 'admission');
        $this->assertSame([$girl->admission_number], $filter(['gender' => 'F']));
        $this->assertSame([$boy->admission_number], $filter(['status' => 'left']));
        $this->assertSame([$boy->admission_number], $filter(['class_id' => $y10->id]));
        $this->assertSame([$girl->admission_number], $filter(['search' => 'Zola']));
        $this->assertSame([$archived->admission_number], $filter(['year' => $old->id]));
        $this->assertSame([$girl->admission_number], $filter(['section_id' => $y8->yearGroup->section_id, 'year' => $this->year->id]));

        $with = $this->props($this->actingAs($admin)->get('/reports/students/student-list?cols=student,date_of_birth'));
        $this->assertArrayHasKey('date_of_birth', $with['rows']['data'][0]);
    }

    public function test_the_student_list_is_limited_to_the_scope_of_the_viewer(): void
    {
        $y8 = $this->classOf('Year 8');
        $y10 = $this->classOf('Year 10');
        $mine = $this->enrolStudent($y10);
        $this->enrolStudent($y8);
        $homeroom = $this->makeUser('homeroom_teacher', 'igcse');
        $this->makeHomeroom($homeroom, $y10);

        $rows = $this->props($this->actingAs($homeroom)->get('/reports/students/student-list'))['rows']['data'];
        $this->assertSame([$mine->admission_number], array_column($rows, 'admission'));
        $this->actingAs($homeroom)->get('/reports/students/student-list?class_id='.$y8->id)->assertForbidden();

        $officer = $this->makeUser('admission_officer');
        $this->assertSame(2, $this->props($this->actingAs($officer)->get('/reports/students/student-list'))['rows']['total']);
    }

    public function test_teaching_assignments_show_a_teacher_only_their_own_rows_and_carry_no_contact_columns(): void
    {
        $y10 = $this->classOf('Year 10');
        $physics = $this->makeSubject('Physics');
        $chem = $this->makeSubject('Chemistry');
        $teacher = $this->makeUser('subject_teacher', 'igcse');
        $colleague = $this->makeUser('subject_teacher', 'igcse');
        $this->assignTeacher($teacher, $y10, $physics);
        $this->assignTeacher($colleague, $y10, $chem);
        $this->makeHomeroom($teacher, $y10);

        $own = $this->props($this->actingAs($teacher)->get('/reports/teaching/teaching-assignments'));
        $this->assertSame(['Physics'], array_column($own['rows']['data'], 'subject'));
        $this->assertSame('Homeroom', $own['rows']['data'][0]['class_role']);
        $this->assertSame([], array_values(array_intersect(array_column($own['columns'], 'key'), ['email', 'phone'])));

        $all = $this->props($this->actingAs($this->makeUser('admin'))->get('/reports/teaching/teaching-assignments'));
        $this->assertEqualsCanonicalizing(['Physics', 'Chemistry'], array_column($all['rows']['data'], 'subject'));

        $head = $this->makeUser('head_of_primary', 'primary');
        $this->assertSame(0, $this->props($this->actingAs($head)->get('/reports/teaching/teaching-assignments'))['rows']['total']);
        $this->actingAs($head)->get('/reports/teaching/teaching-assignments?class_id='.$y10->id)->assertForbidden();
    }
}
