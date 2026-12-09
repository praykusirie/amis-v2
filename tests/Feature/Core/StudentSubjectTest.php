<?php

namespace Tests\Feature\Core;

use App\Models\User;
use App\Modules\Core\Actions\AssignStudentSubjectAction;
use App\Modules\Core\Actions\RemoveStudentSubjectAction;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\StudentSubject;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\YearGroup;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class StudentSubjectTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function userWith(string ...$permissions): User
    {
        $user = User::factory()->create(['is_active' => true]);
        foreach ($permissions as $p) {
            Permission::firstOrCreate(['name' => $p]);
        }
        $user->givePermissionTo($permissions);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user;
    }

    // ── Route registration ────────────────────────────────────────────────────

    public function test_student_subject_routes_are_registered(): void
    {
        $this->assertTrue(Route::has('student-subjects.index'));
        $this->assertTrue(Route::has('student-subjects.show'));
        $this->assertTrue(Route::has('student-subjects.store'));
        $this->assertTrue(Route::has('student-subjects.destroy'));
    }

    // ── Guest redirect ────────────────────────────────────────────────────────

    public function test_guest_is_redirected_on_student_subjects_overview(): void
    {
        $this->get(route('student-subjects.index'))->assertRedirect(route('login'));
    }

    // ── Authorization ─────────────────────────────────────────────────────────

    public function test_user_without_students_subjects_manage_gets_403(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('student-subjects.index'))->assertForbidden();
    }

    public function test_user_with_students_subjects_manage_gets_overview_page(): void
    {
        $user = $this->userWith('students.subjects.manage');
        $this->actingAs($user);

        $this->get(route('student-subjects.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('teaching/student-subjects/overview'));
    }

    // ── AssignStudentSubjectAction ─────────────────────────────────────────────

    public function test_assign_student_subject_requires_students_subject_assign_permission(): void
    {
        $actor = User::factory()->create(['is_active' => true]);
        $section = Section::factory()->create();
        $yg = YearGroup::factory()->create(['section_id' => $section->id]);
        $class = SchoolClass::factory()->create(['year_group_id' => $yg->id]);
        $subject = Subject::factory()->optional()->create(['section_id' => $section->id]);
        $student = Student::factory()->create();
        $year = AcademicYear::factory()->create();
        $action = new AssignStudentSubjectAction;

        $this->expectException(AuthorizationException::class);

        $action->execute($actor, $student, $subject, $class, $year);
    }

    public function test_assign_student_subject_refuses_non_optional_subject(): void
    {
        $section = Section::factory()->create();
        $actor = $this->userWith('students.subject_assign');
        $actor->sections()->attach($section->id);

        $yg = YearGroup::factory()->create(['section_id' => $section->id]);
        $class = SchoolClass::factory()->create(['year_group_id' => $yg->id]);
        $subject = Subject::factory()->create(['section_id' => $section->id, 'is_optional' => false]);
        $student = Student::factory()->create();
        $year = AcademicYear::factory()->create();
        $action = new AssignStudentSubjectAction;

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Only optional subjects');

        $action->execute($actor, $student, $subject, $class, $year);
    }

    public function test_assign_student_subject_refuses_student_not_enrolled(): void
    {
        $section = Section::factory()->create();
        $actor = $this->userWith('students.subject_assign');
        $actor->sections()->attach($section->id);

        $yg = YearGroup::factory()->create(['section_id' => $section->id]);
        $class = SchoolClass::factory()->create(['year_group_id' => $yg->id]);
        $subject = Subject::factory()->optional()->create(['section_id' => $section->id]);
        $student = Student::factory()->create();
        $year = AcademicYear::factory()->create();
        // No enrollment created.
        $action = new AssignStudentSubjectAction;

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('not actively enrolled');

        $action->execute($actor, $student, $subject, $class, $year);
    }

    public function test_assign_student_subject_refuses_duplicate(): void
    {
        $section = Section::factory()->create();
        $actor = $this->userWith('students.subject_assign');
        $actor->sections()->attach($section->id);

        $yg = YearGroup::factory()->create(['section_id' => $section->id]);
        $class = SchoolClass::factory()->create(['year_group_id' => $yg->id]);
        $subject = Subject::factory()->optional()->create(['section_id' => $section->id]);
        $student = Student::factory()->create();
        $year = AcademicYear::factory()->create();
        Enrollment::factory()->create([
            'student_id' => $student->id,
            'class_id' => $class->id,
            'academic_year_id' => $year->id,
            'status' => 'active',
        ]);

        $action = new AssignStudentSubjectAction;
        $action->execute($actor, $student, $subject, $class, $year);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('already enrolled');

        $action->execute($actor, $student, $subject, $class, $year);
    }

    public function test_assign_student_subject_refuses_actor_without_section_access(): void
    {
        $section = Section::factory()->create();
        $actor = $this->userWith('students.subject_assign');
        // No section access.

        $yg = YearGroup::factory()->create(['section_id' => $section->id]);
        $class = SchoolClass::factory()->create(['year_group_id' => $yg->id]);
        $subject = Subject::factory()->optional()->create(['section_id' => $section->id]);
        $student = Student::factory()->create();
        $year = AcademicYear::factory()->create();
        Enrollment::factory()->create([
            'student_id' => $student->id,
            'class_id' => $class->id,
            'academic_year_id' => $year->id,
            'status' => 'active',
        ]);

        $action = new AssignStudentSubjectAction;

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('do not have access');

        $action->execute($actor, $student, $subject, $class, $year);
    }

    public function test_assign_student_subject_creates_record_and_audits(): void
    {
        $section = Section::factory()->create();
        $actor = $this->userWith('students.subject_assign');
        $actor->sections()->attach($section->id);

        $yg = YearGroup::factory()->create(['section_id' => $section->id]);
        $class = SchoolClass::factory()->create(['year_group_id' => $yg->id]);
        $subject = Subject::factory()->optional()->create(['section_id' => $section->id]);
        $student = Student::factory()->create();
        $year = AcademicYear::factory()->create();
        Enrollment::factory()->create([
            'student_id' => $student->id,
            'class_id' => $class->id,
            'academic_year_id' => $year->id,
            'status' => 'active',
        ]);

        $action = new AssignStudentSubjectAction;
        $result = $action->execute($actor, $student, $subject, $class, $year);

        $this->assertDatabaseHas('student_subjects', ['id' => $result->id]);
        $this->assertDatabaseHas('audit_events', ['action' => 'student_subject.assigned']);
    }

    // ── RemoveStudentSubjectAction ─────────────────────────────────────────────

    public function test_remove_student_subject_deletes_and_audits(): void
    {
        $actor = $this->userWith('students.subject_assign');
        $section = Section::factory()->create();
        $actor->sections()->attach($section->id);

        $yg = YearGroup::factory()->create(['section_id' => $section->id]);
        $class = SchoolClass::factory()->create(['year_group_id' => $yg->id]);
        $ss = StudentSubject::factory()->create(['class_id' => $class->id]);

        $action = new RemoveStudentSubjectAction;
        $action->execute($actor, $ss);

        $this->assertDatabaseMissing('student_subjects', ['id' => $ss->id]);
        $this->assertDatabaseHas('audit_events', ['action' => 'student_subject.removed']);
    }
}
