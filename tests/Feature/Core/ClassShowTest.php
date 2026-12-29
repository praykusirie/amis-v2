<?php

namespace Tests\Feature\Core;

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\ClassStaff;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\TeacherAssignment;
use App\Modules\Core\Models\YearGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ClassShowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function admin(string ...$permissions): User
    {
        $user = User::factory()->create(['two_factor_secret' => 'x', 'two_factor_confirmed_at' => now()]);
        foreach ($permissions as $name) {
            Permission::firstOrCreate(['name' => $name]);
        }
        $user->givePermissionTo($permissions);
        $user->assignRole(Role::firstOrCreate(['name' => 'admin']));
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user;
    }

    private function scoped(Section $section, string ...$permissions): User
    {
        $user = User::factory()->create();
        foreach ($permissions as $name) {
            Permission::firstOrCreate(['name' => $name]);
        }
        $user->givePermissionTo($permissions);
        $user->sections()->attach($section->id);
        // A teacher linked to the class, with only the permissions the test gives: the class page is for linked staff and leaders.
        SchoolClass::query()->whereHas('yearGroup', fn ($q) => $q->where('section_id', $section->id))->get()
            ->each(fn (SchoolClass $c) => ClassStaff::create(['class_id' => $c->id, 'user_id' => $user->id, 'role' => 'assistant']));
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user;
    }

    private function classIn(Section $section): SchoolClass
    {
        $yearGroup = YearGroup::factory()->create(['section_id' => $section->id, 'name' => 'Year 1']);

        return SchoolClass::factory()->create(['year_group_id' => $yearGroup->id, 'stream' => 'A']);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $class = $this->classIn(Section::factory()->create());

        $this->get(route('classes.show', $class))->assertRedirect(route('login'));
    }

    public function test_user_without_view_permission_gets_403(): void
    {
        $class = $this->classIn(Section::factory()->create());

        $this->actingAs(User::factory()->create())->get(route('classes.show', $class))->assertForbidden();
    }

    public function test_user_outside_the_class_section_gets_403(): void
    {
        $class = $this->classIn(Section::factory()->create());
        $user = User::factory()->create();
        Permission::firstOrCreate(['name' => 'classes.view']);
        $user->givePermissionTo('classes.view');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($user)->get(route('classes.show', $class))->assertForbidden();
    }

    public function test_details_show_real_students_staff_and_subjects_for_the_current_year(): void
    {
        $class = $this->classIn(Section::factory()->create());
        $year = AcademicYear::factory()->current()->create();
        $old = AcademicYear::factory()->create();

        Enrollment::factory()->count(2)->create(['class_id' => $class->id, 'academic_year_id' => $year->id, 'status' => 'active']);
        Enrollment::factory()->create(['class_id' => $class->id, 'academic_year_id' => $old->id, 'status' => 'active']);

        $teacher = User::factory()->create(['name' => 'Ms Teresa']);
        ClassStaff::create(['class_id' => $class->id, 'user_id' => $teacher->id, 'role' => 'homeroom']);
        $subject = Subject::factory()->create(['name' => 'Class Show Maths']);
        TeacherAssignment::create(['user_id' => $teacher->id, 'class_id' => $class->id, 'subject_id' => $subject->id, 'academic_year_id' => $year->id]);

        $this->actingAs($this->admin('classes.view', 'classes.manage', 'students.view', 'class_staff.view', 'teacher_assignments.view'))
            ->get(route('classes.show', $class))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('core/classes/show')
                ->where('schoolClass.display_name', 'Year 1A')
                ->where('stats.students', 2)
                ->where('stats.staff', 1)
                ->where('stats.subjects', 1)
                ->where('staff.0.name', 'Ms Teresa')
                ->where('staff.0.role', 'homeroom')
                ->where('subjects.0.subject', 'Class Show Maths')
                ->where('subjects.0.teacher', 'Ms Teresa')
                ->where('can.manage', true)
                ->where('can.viewStudents', true));
    }

    public function test_details_work_when_no_year_is_current(): void
    {
        $section = Section::factory()->create();
        $class = $this->classIn($section);

        $this->actingAs($this->scoped($section, 'classes.view'))->get(route('classes.show', $class))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('stats.students', 0)->where('can.manage', false));
    }

    public function test_class_count_cards_use_the_enrollment_status_active_only(): void
    {
        $class = $this->classIn(Section::factory()->create());
        $year = AcademicYear::factory()->current()->create();
        Enrollment::factory()->create(['class_id' => $class->id, 'academic_year_id' => $year->id, 'status' => 'transferred']);

        $this->actingAs($this->admin('classes.view'))->get(route('classes.show', $class))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('stats.students', 0));
    }

    public function test_student_link_flag_is_off_without_the_students_permission(): void
    {
        $section = Section::factory()->create();
        $class = $this->classIn($section);

        $this->actingAs($this->scoped($section, 'classes.view'))->get(route('classes.show', $class))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('can.viewStudents', false));
    }

    public function test_staff_and_teacher_names_are_not_sent_without_their_permissions(): void
    {
        $section = Section::factory()->create();
        $class = $this->classIn($section);
        $year = AcademicYear::factory()->current()->create();
        $teacher = User::factory()->create(['name' => 'Hidden Teacher Name']);
        ClassStaff::create(['class_id' => $class->id, 'user_id' => $teacher->id, 'role' => 'homeroom']);
        TeacherAssignment::create([
            'user_id' => $teacher->id,
            'class_id' => $class->id,
            'subject_id' => Subject::factory()->create()->id,
            'academic_year_id' => $year->id,
        ]);

        $response = $this->actingAs($this->scoped($section, 'classes.view'))->get(route('classes.show', $class))->assertOk();

        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->where('staff', [])
            ->where('subjects', [])
            ->where('stats.staff', null)
            ->where('stats.subjects', null));
        $this->assertStringNotContainsString('Hidden Teacher Name', $response->getContent());
    }

    public function test_staff_names_need_only_the_staff_permission_and_teachers_only_the_assignment_permission(): void
    {
        $section = Section::factory()->create();
        $class = $this->classIn($section);
        $year = AcademicYear::factory()->current()->create();
        $teacher = User::factory()->create(['name' => 'Visible Staff Name']);
        ClassStaff::create(['class_id' => $class->id, 'user_id' => $teacher->id, 'role' => 'homeroom']);
        TeacherAssignment::create([
            'user_id' => $teacher->id,
            'class_id' => $class->id,
            'subject_id' => Subject::factory()->create()->id,
            'academic_year_id' => $year->id,
        ]);

        $this->actingAs($this->scoped($section, 'classes.view', 'class_staff.view'))->get(route('classes.show', $class))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('stats.staff', 2)
                ->where('stats.subjects', null)
                ->where('subjects', []));

        $this->actingAs($this->scoped($section, 'classes.view', 'teacher_assignments.view'))->get(route('classes.show', $class))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('staff', [])
                ->where('stats.staff', null)
                ->where('stats.subjects', 1));
    }
}
