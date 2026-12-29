<?php

namespace Tests\Feature\Core;

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\YearGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class GlobalSearchTest extends TestCase
{
    use RefreshDatabase;

    private AcademicYear $year;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->year = AcademicYear::query()->where('is_current', true)->first() ?? AcademicYear::factory()->create(['is_current' => true]);
    }

    private function classIn(Section $section, string $yearGroupName, string $stream = 'A'): SchoolClass
    {
        $yearGroup = YearGroup::factory()->create(['section_id' => $section->id, 'name' => $yearGroupName]);

        return SchoolClass::factory()->create(['year_group_id' => $yearGroup->id, 'stream' => $stream]);
    }

    private function enrol(SchoolClass $class, string $first, string $last, string $admission): Student
    {
        $student = Student::factory()->create(['first_name' => $first, 'last_name' => $last, 'admission_number' => $admission]);
        Enrollment::factory()->create([
            'student_id' => $student->id,
            'class_id' => $class->id,
            'academic_year_id' => $this->year->id,
            'starts_on' => now()->startOfYear()->format('Y-m-d'),
        ]);

        return $student;
    }

    private function scoped(Section $section, string ...$permissions): User
    {
        $user = User::factory()->withConfirmedTwoFactor()->create();
        foreach ($permissions as $name) {
            Permission::firstOrCreate(['name' => $name]);
        }
        $user->givePermissionTo($permissions);
        $user->sections()->attach($section->id);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user;
    }

    private function search(User $user, string $q)
    {
        return $this->actingAs($user)->getJson(route('search.index', ['q' => $q]));
    }

    public function test_a_viewer_finds_students_only_in_their_own_section(): void
    {
        $mine = Section::factory()->create();
        $other = Section::factory()->create();
        $this->enrol($this->classIn($mine, 'Year 3'), 'Zuri', 'Mwangi', 'AMI-1001');
        $this->enrol($this->classIn($other, 'Year 7'), 'Zuri', 'Otieno', 'AMI-2002');
        $teacher = $this->scoped($mine, 'students.view');

        $names = collect($this->search($teacher, 'Zuri')->assertOk()->json('students'))->pluck('name')->all();

        $this->assertSame(['Zuri Mwangi'], $names);
    }

    public function test_students_are_found_by_admission_number_and_by_a_full_name(): void
    {
        $section = Section::factory()->create();
        $this->enrol($this->classIn($section, 'Year 3'), 'Amani', 'Kilonzo', 'AMI-7777');
        $viewer = $this->scoped($section, 'students.view');

        $this->assertCount(1, $this->search($viewer, 'AMI-7777')->json('students'));
        $this->assertCount(1, $this->search($viewer, 'Amani Kilonzo')->json('students'));
        $this->assertCount(0, $this->search($viewer, 'Amani Nobody')->json('students'));
    }

    public function test_results_carry_a_link_and_no_personal_details(): void
    {
        $section = Section::factory()->create();
        $student = $this->enrol($this->classIn($section, 'Year 3'), 'Neema', 'Salim', 'AMI-5005');
        $viewer = $this->scoped($section, 'students.view');

        $row = $this->search($viewer, 'Neema')->json('students.0');

        $this->assertSame(route('students.show', $student, false), $row['href']);
        $this->assertSame(['detail', 'has_photo', 'href', 'id', 'name'], collect($row)->keys()->sort()->values()->all());
        $this->assertStringNotContainsString((string) $student->date_of_birth, json_encode($row));
    }

    public function test_a_viewer_without_the_permission_gets_an_empty_group(): void
    {
        $section = Section::factory()->create();
        $this->enrol($this->classIn($section, 'Year 3'), 'Hidden', 'Pupil', 'AMI-3003');
        $nobody = $this->scoped($section);

        $json = $this->search($nobody, 'Hidden')->assertOk()->json();

        $this->assertSame([], $json['students']);
        $this->assertSame([], $json['staff']);
        $this->assertSame([], $json['classes']);
    }

    public function test_classes_are_limited_to_the_viewers_sections(): void
    {
        $mine = Section::factory()->create();
        $other = Section::factory()->create();
        $this->classIn($mine, 'Year 3 Zebra', 'A');
        $this->classIn($other, 'Year 7 Zebra', 'B');
        $viewer = $this->scoped($mine, 'classes.view');

        $classes = $this->search($viewer, 'Zebra')->assertOk()->json('classes');

        $this->assertCount(1, $classes);
        $this->assertStringContainsString('Year 3 Zebra', $classes[0]['name']);
    }

    public function test_staff_are_found_by_name_and_email_only_for_full_staff_viewers(): void
    {
        $section = Section::factory()->create();
        $colleague = User::factory()->create(['name' => 'Baraka Ndege', 'email' => 'baraka.unique@example.test']);
        $colleague->sections()->attach($section->id);
        $full = $this->scoped($section, 'staff.view');
        $limited = $this->scoped($section, 'staff.roles.assign_limited');

        $this->assertSame(['Baraka Ndege'], collect($this->search($full, 'baraka.unique')->json('staff'))->pluck('name')->all());
        $this->assertSame(['Baraka Ndege'], collect($this->search($full, 'Ndege')->json('staff'))->pluck('name')->all());
        $this->assertSame([], $this->search($limited, 'baraka.unique')->json('staff'));
        $this->assertSame(['Baraka Ndege'], collect($this->search($limited, 'Ndege')->json('staff'))->pluck('name')->all());
    }

    public function test_a_super_admin_is_never_listed_to_other_viewers(): void
    {
        $section = Section::factory()->create();
        $boss = User::factory()->create(['name' => 'Rootly Boss']);
        $boss->assignRole(Role::firstOrCreate(['name' => 'super_admin']));
        $viewer = $this->scoped($section, 'staff.view');

        $this->assertSame([], $this->search($viewer, 'Rootly')->json('staff'));
    }

    public function test_short_queries_return_nothing_and_each_group_stops_at_five(): void
    {
        $section = Section::factory()->create();
        $class = $this->classIn($section, 'Year 3');
        foreach (range(1, 8) as $n) {
            $this->enrol($class, 'Lola', 'Pupil'.$n, 'AMI-90'.$n);
        }
        $viewer = $this->scoped($section, 'students.view');

        $this->assertSame([], $this->search($viewer, 'L')->assertOk()->json('students'));
        $this->assertCount(5, $this->search($viewer, 'Lola')->json('students'));
    }

    public function test_wildcard_characters_are_matched_literally(): void
    {
        $section = Section::factory()->create();
        $this->enrol($this->classIn($section, 'Year 3'), 'Pascal', 'Ordinary', 'AMI-4004');
        $viewer = $this->scoped($section, 'students.view');

        $this->assertSame([], $this->search($viewer, '%%')->assertOk()->json('students'));
    }

    public function test_guests_cannot_search(): void
    {
        $this->getJson(route('search.index', ['q' => 'anything']))->assertUnauthorized();
    }
}
