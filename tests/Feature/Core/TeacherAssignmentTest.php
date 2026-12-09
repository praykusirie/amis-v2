<?php

namespace Tests\Feature\Core;

use App\Models\User;
use App\Modules\Core\Actions\AssignTeacherAction;
use App\Modules\Core\Actions\RemoveTeacherAssignmentAction;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\TeacherAssignment;
use App\Modules\Core\Models\YearGroup;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class TeacherAssignmentTest extends TestCase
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

    private function staffUser(): User
    {
        $role = Role::firstOrCreate(['name' => 'subject_teacher']);
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user;
    }

    // ── Route registration ────────────────────────────────────────────────────

    public function test_teacher_assignment_routes_are_registered(): void
    {
        $this->assertTrue(Route::has('teacher-assignments.index'));
        $this->assertTrue(Route::has('teacher-assignments.show'));
        $this->assertTrue(Route::has('teacher-assignments.store'));
        $this->assertTrue(Route::has('teacher-assignments.destroy'));
    }

    // ── Guest redirect ────────────────────────────────────────────────────────

    public function test_guest_is_redirected_on_teacher_assignments_overview(): void
    {
        $this->get(route('teacher-assignments.index'))->assertRedirect(route('login'));
    }

    // ── Authorization ─────────────────────────────────────────────────────────

    public function test_user_without_teaching_load_manage_gets_403(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('teacher-assignments.index'))->assertForbidden();
    }

    public function test_user_with_teaching_load_manage_gets_overview_page(): void
    {
        $user = $this->userWith('teaching_load.manage');
        $this->actingAs($user);

        $this->get(route('teacher-assignments.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('teaching/teacher-assignments/overview'));
    }

    // ── AssignTeacherAction ────────────────────────────────────────────────────

    public function test_assign_teacher_requires_teaching_load_manage_permission(): void
    {
        $actor = User::factory()->create(['is_active' => true]);
        $section = Section::factory()->create();
        $yg = YearGroup::factory()->create(['section_id' => $section->id]);
        $class = SchoolClass::factory()->create(['year_group_id' => $yg->id]);
        $subject = Subject::factory()->create(['section_id' => $section->id]);
        $year = AcademicYear::factory()->create();
        $teacher = $this->staffUser();
        $action = new AssignTeacherAction;

        $this->expectException(AuthorizationException::class);

        $action->execute($actor, $teacher, $class, $subject, $year);
    }

    public function test_assign_teacher_refuses_inactive_teacher(): void
    {
        $section = Section::factory()->create();
        $actor = $this->userWith('teaching_load.manage');
        $actor->sections()->attach($section->id);

        $yg = YearGroup::factory()->create(['section_id' => $section->id]);
        $class = SchoolClass::factory()->create(['year_group_id' => $yg->id]);
        $subject = Subject::factory()->create(['section_id' => $section->id]);
        $year = AcademicYear::factory()->create();

        $teacher = $this->staffUser();
        $teacher->update(['is_active' => false]);
        $action = new AssignTeacherAction;

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('not active');

        $action->execute($actor, $teacher, $class, $subject, $year);
    }

    public function test_assign_teacher_refuses_cross_section_subject(): void
    {
        $section1 = Section::factory()->create();
        $section2 = Section::factory()->create();
        $actor = $this->userWith('teaching_load.manage');
        $actor->sections()->attach([$section1->id, $section2->id]);

        $yg = YearGroup::factory()->create(['section_id' => $section1->id]);
        $class = SchoolClass::factory()->create(['year_group_id' => $yg->id]);
        $subject = Subject::factory()->create(['section_id' => $section2->id]); // different section
        $year = AcademicYear::factory()->create();
        $teacher = $this->staffUser();
        $action = new AssignTeacherAction;

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('different sections');

        $action->execute($actor, $teacher, $class, $subject, $year);
    }

    public function test_assign_teacher_refuses_duplicate_assignment(): void
    {
        $section = Section::factory()->create();
        $actor = $this->userWith('teaching_load.manage');
        $actor->sections()->attach($section->id);

        $yg = YearGroup::factory()->create(['section_id' => $section->id]);
        $class = SchoolClass::factory()->create(['year_group_id' => $yg->id]);
        $subject = Subject::factory()->create(['section_id' => $section->id]);
        $year = AcademicYear::factory()->create();
        $teacher = $this->staffUser();
        $action = new AssignTeacherAction;

        $action->execute($actor, $teacher, $class, $subject, $year);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('already exists');

        $action->execute($actor, $teacher, $class, $subject, $year);
    }

    public function test_assign_teacher_refuses_actor_without_section_access(): void
    {
        $section = Section::factory()->create();
        $actor = $this->userWith('teaching_load.manage');
        // No section attached to actor.

        $yg = YearGroup::factory()->create(['section_id' => $section->id]);
        $class = SchoolClass::factory()->create(['year_group_id' => $yg->id]);
        $subject = Subject::factory()->create(['section_id' => $section->id]);
        $year = AcademicYear::factory()->create();
        $teacher = $this->staffUser();
        $action = new AssignTeacherAction;

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('do not have access');

        $action->execute($actor, $teacher, $class, $subject, $year);
    }

    public function test_assign_teacher_creates_assignment_and_audits(): void
    {
        $section = Section::factory()->create();
        $actor = $this->userWith('teaching_load.manage');
        $actor->sections()->attach($section->id);

        $yg = YearGroup::factory()->create(['section_id' => $section->id]);
        $class = SchoolClass::factory()->create(['year_group_id' => $yg->id]);
        $subject = Subject::factory()->create(['section_id' => $section->id]);
        $year = AcademicYear::factory()->create();
        $teacher = $this->staffUser();
        $action = new AssignTeacherAction;

        $result = $action->execute($actor, $teacher, $class, $subject, $year);

        $this->assertDatabaseHas('teacher_assignments', ['id' => $result->id]);
        $this->assertDatabaseHas('audit_events', ['action' => 'teacher_assignment.created']);
    }

    // ── RemoveTeacherAssignmentAction ─────────────────────────────────────────

    public function test_remove_teacher_assignment_deletes_and_audits(): void
    {
        $actor = $this->userWith('teaching_load.manage');
        $section = Section::factory()->create();
        $actor->sections()->attach($section->id);

        $yg = YearGroup::factory()->create(['section_id' => $section->id]);
        $class = SchoolClass::factory()->create(['year_group_id' => $yg->id]);
        $ta = TeacherAssignment::factory()->create(['class_id' => $class->id]);

        $action = new RemoveTeacherAssignmentAction;
        $action->execute($actor, $ta);

        $this->assertDatabaseMissing('teacher_assignments', ['id' => $ta->id]);
        $this->assertDatabaseHas('audit_events', ['action' => 'teacher_assignment.removed']);
    }
}
