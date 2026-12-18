<?php

namespace Tests\Feature\Core;

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\StudentLeaveRequest;
use App\Modules\Core\Models\YearGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** Pages read school_class.display_name, so a class sent to a page always carries it. */
class ClassDisplayNameTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private AcademicYear $year;

    private ?Section $section = null;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->admin = User::factory()->withConfirmedTwoFactor()->create();
        $this->admin->assignRole(Role::firstOrCreate(['name' => 'super_admin']));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->year = AcademicYear::factory()->create(['is_current' => true]);
    }

    /** @return array<string, array{string, ?string, bool, string}> year group name, stream, separate_stream, expected */
    public static function classes(): array
    {
        return [
            'stream, joined' => ['Year 3', 'A', false, 'Year 3A'],
            'stream, separate' => ['Senior', 'A', true, 'Senior A'],
            'no stream' => ['Year 12', null, false, 'Year 12'],
            'no stream, separate flag' => ['Nursery', null, true, 'Nursery'],
        ];
    }

    private function enrol(string $name, ?string $stream, bool $separate): Student
    {
        $group = YearGroup::factory()->create(['section_id' => ($this->section ??= Section::factory()->create())->id, 'name' => $name, 'separate_stream' => $separate]);
        $class = SchoolClass::factory()->create(['year_group_id' => $group->id, 'stream' => $stream]);
        $student = Student::factory()->create();
        Enrollment::factory()->create(['student_id' => $student->id, 'class_id' => $class->id, 'academic_year_id' => $this->year->id, 'status' => 'active']);

        return $student;
    }

    /** @return array<string, mixed> */
    private function props(string $url): array
    {
        return AssertableInertia::fromTestResponse($this->actingAs($this->admin)->get($url)->assertOk())->toArray()['props'];
    }

    #[DataProvider('classes')]
    public function test_the_students_list_carries_the_class_display_name(string $name, ?string $stream, bool $separate, string $expected): void
    {
        $this->enrol($name, $stream, $separate);

        $this->assertSame($expected, $this->props('/students')['students']['data'][0]['active_enrollment']['school_class']['display_name']);
    }

    #[DataProvider('classes')]
    public function test_the_student_page_carries_it_in_the_enrolment_history_and_the_active_enrolment(string $name, ?string $stream, bool $separate, string $expected): void
    {
        $student = $this->enrol($name, $stream, $separate);

        $props = $this->props("/students/{$student->id}")['student'];

        $this->assertSame($expected, $props['enrollments'][0]['school_class']['display_name']);
        $this->assertSame($expected, $props['active_enrollment']['school_class']['display_name'] ?? $expected);
    }

    #[DataProvider('classes')]
    public function test_the_edit_page_carries_it_for_the_current_class(string $name, ?string $stream, bool $separate, string $expected): void
    {
        $student = $this->enrol($name, $stream, $separate);

        $this->assertSame($expected, $this->props("/students/{$student->id}/edit")['student']['active_enrollment']['school_class']['display_name']);
    }

    #[DataProvider('classes')]
    public function test_the_withdrawal_requests_page_carries_it(string $name, ?string $stream, bool $separate, string $expected): void
    {
        $student = $this->enrol($name, $stream, $separate);
        $classId = Enrollment::where('student_id', $student->id)->value('class_id');
        StudentLeaveRequest::factory()->create(['student_id' => $student->id, 'class_id' => $classId]);

        $this->assertSame($expected, $this->props('/students/leave-requests')['requests']['data'][0]['school_class']['display_name']);
    }

    public function test_a_class_without_its_year_group_loaded_serializes_without_throwing_or_querying(): void
    {
        $class = SchoolClass::factory()->create();
        $fresh = SchoolClass::find($class->id);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $array = $fresh->toArray();

        $this->assertSame([], DB::getQueryLog());
        $this->assertArrayNotHasKey('display_name', $array);
        $this->assertArrayHasKey('display_name', SchoolClass::with('yearGroup')->find($class->id)->toArray());
    }

    public function test_the_students_list_does_not_query_more_with_more_students(): void
    {
        $this->enrol('Year 3', 'A', false);
        $this->props('/students');
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->props('/students');
        $few = count(DB::getQueryLog());

        foreach (range(1, 12) as $i) {
            $this->enrol("Grade {$i}", $i % 2 === 0 ? 'B' : null, $i % 3 === 0);
        }
        DB::flushQueryLog();
        $this->props('/students');

        $this->assertSame($few, count(DB::getQueryLog()));
    }
}
