<?php

namespace Tests\Feature\Core;

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\StudentSubject;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\TeacherAssignment;
use App\Modules\Core\Models\YearGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** The all-classes pages show how many teacher assignments or optional-subject enrolments each class has this year. */
class OverviewCountsTest extends TestCase
{
    use RefreshDatabase;

    private Section $primary;

    private Section $secondary;

    private AcademicYear $year;

    private AcademicYear $oldYear;

    /** @var array<string, SchoolClass> */
    private array $classes = [];

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->primary = Section::factory()->create(['code' => 'primary', 'name' => 'Primary']);
        $this->secondary = Section::factory()->create(['code' => 'igcse', 'name' => 'IGCSE']);
        $this->year = AcademicYear::factory()->create(['is_current' => true]);
        $this->oldYear = AcademicYear::factory()->create(['is_current' => false, 'start_date' => '2020-01-01', 'end_date' => '2020-12-31']);

        foreach (['Year 3' => $this->primary, 'Year 10' => $this->secondary] as $name => $section) {
            $yg = YearGroup::factory()->create(['section_id' => $section->id, 'name' => $name]);
            foreach (['A', 'B'] as $stream) {
                $this->classes[$name.$stream] = SchoolClass::factory()->create(['year_group_id' => $yg->id, 'stream' => $stream]);
            }
        }
    }

    private function admin(): User
    {
        $user = User::factory()->withConfirmedTwoFactor()->create(['is_active' => true]);
        $user->assignRole(Role::firstOrCreate(['name' => 'admin']));
        foreach (['teaching_load.manage', 'students.subject_assign'] as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
            $user->givePermissionTo($permission);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user;
    }

    private function headOf(Section $section): User
    {
        $user = User::factory()->create(['is_active' => true]);
        foreach (['teaching_load.manage', 'students.subject_assign'] as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
            $user->givePermissionTo($permission);
        }
        $user->sections()->attach($section->id);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user;
    }

    private function assign(string $class, AcademicYear $year, int $times = 1): void
    {
        $subject = Subject::factory()->create(['section_id' => $this->classes[$class]->yearGroup->section_id]);
        for ($i = 0; $i < $times; $i++) {
            TeacherAssignment::create([
                'user_id' => User::factory()->create(['is_active' => true])->id,
                'class_id' => $this->classes[$class]->id,
                'subject_id' => $subject->id,
                'academic_year_id' => $year->id,
            ]);
        }
    }

    private function enrol(string $class, AcademicYear $year, int $subjects = 1): void
    {
        $student = Student::factory()->create();
        for ($i = 0; $i < $subjects; $i++) {
            StudentSubject::create([
                'student_id' => $student->id,
                'subject_id' => Subject::factory()->create(['section_id' => $this->classes[$class]->yearGroup->section_id, 'is_optional' => true])->id,
                'class_id' => $this->classes[$class]->id,
                'academic_year_id' => $year->id,
            ]);
        }
    }

    /** @return array<int, int> class id => count */
    private function counts(string $url, string $field, User $actor): array
    {
        $response = $this->actingAs($actor)->get($url)->assertOk();
        $classes = $response->viewData('page')['props']['classes'];

        return collect($classes)->mapWithKeys(fn (array $c) => [$c['id'] => $c[$field]])->all();
    }

    public function test_teacher_assignment_counts_cover_the_current_year_only(): void
    {
        $this->assign('Year 3A', $this->year, 3);
        $this->assign('Year 3A', $this->oldYear, 2);
        $this->assign('Year 10B', $this->year);

        $counts = $this->counts('/teacher-assignments', 'teacher_assignments_count', $this->admin());

        $this->assertSame(3, $counts[$this->classes['Year 3A']->id], 'last year\'s rows are not counted');
        $this->assertSame(0, $counts[$this->classes['Year 3B']->id]);
        $this->assertSame(1, $counts[$this->classes['Year 10B']->id]);
        $this->assertSame(0, $counts[$this->classes['Year 10A']->id]);
    }

    public function test_enrolment_counts_cover_the_current_year_only(): void
    {
        $this->enrol('Year 10A', $this->year, 3);
        $this->enrol('Year 10A', $this->oldYear, 2);

        $counts = $this->counts('/student-subjects', 'student_subjects_count', $this->admin());

        $this->assertSame(3, $counts[$this->classes['Year 10A']->id]);
        $this->assertSame(0, $counts[$this->classes['Year 10B']->id]);
    }

    public function test_a_head_only_sees_counts_for_the_classes_of_their_own_section(): void
    {
        $this->assign('Year 3A', $this->year, 2);
        $this->assign('Year 10A', $this->year, 4);

        $counts = $this->counts('/teacher-assignments', 'teacher_assignments_count', $this->headOf($this->primary));

        $this->assertSame(2, $counts[$this->classes['Year 3A']->id]);
        $this->assertArrayNotHasKey($this->classes['Year 10A']->id, $counts);
    }

    public function test_the_counts_are_one_query_whatever_the_number_of_classes(): void
    {
        foreach (['Year 3A', 'Year 3B', 'Year 10A', 'Year 10B'] as $class) {
            $this->assign($class, $this->year, 2);
            $this->enrol($class, $this->year, 2);
        }
        $admin = $this->admin();

        foreach (['/teacher-assignments', '/student-subjects'] as $url) {
            $this->actingAs($admin)->get($url); // warm up the permission cache
            DB::enableQueryLog();
            $this->actingAs($admin)->get($url)->assertOk();
            $withFour = count(DB::getQueryLog());
            DB::flushQueryLog();

            foreach (range(1, 8) as $n) {
                SchoolClass::factory()->create(['year_group_id' => $this->classes['Year 3A']->year_group_id, 'stream' => 'X'.$n]);
            }
            DB::flushQueryLog();
            $this->actingAs($admin)->get($url)->assertOk();
            $withTwelve = count(DB::getQueryLog());
            DB::disableQueryLog();
            DB::flushQueryLog();

            $this->assertSame($withFour, $withTwelve, "{$url} runs a query per class");
            SchoolClass::where('stream', 'like', 'X%')->delete();
        }
    }
}
