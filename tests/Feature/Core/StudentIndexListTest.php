<?php

namespace Tests\Feature\Core;

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\ClassStaff;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\YearGroup;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

beforeEach(function () {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

function listAdmin(): User
{
    $user = User::factory()->withConfirmedTwoFactor()->create();
    $user->assignRole(Role::firstOrCreate(['name' => 'super_admin']));
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $user;
}

/** @return array{class: SchoolClass, year: AcademicYear, section: Section} */
function listClass(int $sort = 1, ?string $stream = null): array
{
    $year = AcademicYear::query()->where('is_current', true)->first() ?? AcademicYear::factory()->create(['is_current' => true]);
    $section = Section::factory()->create();
    $yg = YearGroup::factory()->create(['section_id' => $section->id, 'sort_order' => $sort]);
    $class = SchoolClass::factory()->create(['year_group_id' => $yg->id, 'stream' => $stream]);

    return compact('class', 'year', 'section');
}

function listStudent(array $ctx, string $last, string $first = 'Ann', array $attrs = [], ?string $startsOn = null): Student
{
    $student = Student::factory()->create(['last_name' => $last, 'first_name' => $first] + $attrs);
    Enrollment::factory()->create([
        'student_id' => $student->id,
        'class_id' => $ctx['class']->id,
        'academic_year_id' => $ctx['year']->id,
        'starts_on' => $startsOn ?? now()->startOfYear()->format('Y-m-d'),
    ]);

    return $student;
}

function listProps($response): array
{
    return AssertableInertia::fromTestResponse($response)->toArray()['props'];
}

function lastNames($response): array
{
    return collect(listProps($response)['students']['data'])->pluck('last_name')->all();
}

test('students list sorts by name by default and by whitelisted columns', function () {
    $this->actingAs(listAdmin());
    $a = listClass(2);
    $b = listClass(1);
    listStudent($a, 'Zed', startsOn: '2024-01-10');
    listStudent($b, 'Mia', startsOn: '2025-03-01');
    listStudent($a, 'Abe', startsOn: '2023-05-05');

    expect(lastNames($this->get(route('students.index'))))->toBe(['Abe', 'Mia', 'Zed']);
    expect(lastNames($this->get(route('students.index', ['sort' => 'name', 'dir' => 'desc']))))->toBe(['Zed', 'Mia', 'Abe']);
    // class: year group sort_order (b=1 first, then a=2)
    expect(lastNames($this->get(route('students.index', ['sort' => 'class']))))->toBe(['Mia', 'Abe', 'Zed']);
    expect(lastNames($this->get(route('students.index', ['sort' => 'admitted', 'dir' => 'desc']))))->toBe(['Mia', 'Zed', 'Abe']);
});

test('students list ignores an unknown sort column', function () {
    $this->actingAs(listAdmin());
    $ctx = listClass();
    listStudent($ctx, 'Beta');
    listStudent($ctx, 'Alpha');

    $response = $this->get(route('students.index', ['sort' => 'password; drop table students', 'dir' => 'sideways']));

    $response->assertOk();
    expect(lastNames($response))->toBe(['Alpha', 'Beta']);
    expect(listProps($response)['filters'])->not->toHaveKey('sort');
});

test('sorting by class does not hide students that have no active enrolment', function () {
    $this->actingAs(listAdmin());
    $ctx = listClass();
    listStudent($ctx, 'Enrolled');
    Student::factory()->create(['last_name' => 'Unplaced']);

    expect(lastNames($this->get(route('students.index', ['sort' => 'class']))))->toHaveCount(2);
});

test('students list filters by search, section, class and status', function () {
    $this->actingAs(listAdmin());
    $a = listClass();
    $b = listClass();
    listStudent($a, 'Kimaro', 'Neema', ['admission_number' => 'AMI-0001']);
    listStudent($b, 'Mushi', 'Joel', ['admission_number' => 'AMI-0002']);
    listStudent($b, 'Lyimo', 'Rose', ['admission_number' => 'AMI-0003', 'status' => 'left']);

    expect(lastNames($this->get(route('students.index', ['search' => 'neema']))))->toBe(['Kimaro']);
    expect(lastNames($this->get(route('students.index', ['search' => 'AMI-0002']))))->toBe(['Mushi']);
    expect(lastNames($this->get(route('students.index', ['section_id' => $b['section']->id]))))->toBe(['Lyimo', 'Mushi']);
    expect(lastNames($this->get(route('students.index', ['class_id' => $a['class']->id]))))->toBe(['Kimaro']);
    expect(lastNames($this->get(route('students.index', ['status' => 'left']))))->toBe(['Lyimo']);
    // The page sends nothing for "All", but an empty value must also mean no filter.
    expect(lastNames($this->get(route('students.index', ['status' => '', 'class_id' => '', 'section_id' => '']))))->toHaveCount(3);
});

test('filtering and sorting by class together does not confuse the status column', function () {
    $this->actingAs(listAdmin());
    $ctx = listClass();
    listStudent($ctx, 'Stays');
    listStudent($ctx, 'Gone', attrs: ['status' => 'left']);

    expect(lastNames($this->get(route('students.index', ['status' => 'active', 'sort' => 'class']))))->toBe(['Stays']);
});

test('students list query count does not grow with the number of students', function () {
    $this->actingAs(listAdmin());
    $ctx = listClass();
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('students.index', ['sort' => 'class']))->assertOk();

        return count(DB::getQueryLog());
    };

    foreach (range(1, 5) as $i) {
        listStudent($ctx, "Few{$i}");
    }
    $count(); // warm-up
    $five = $count();

    foreach (range(1, 25) as $i) {
        listStudent($ctx, "More{$i}");
    }

    expect($count())->toBe($five);
});

test('a homeroom teacher only ever sees students of their own class', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $mine = listClass();
    $other = listClass();
    listStudent($mine, 'Mine');
    listStudent($other, 'Theirs');

    $teacher = User::factory()->create();
    $teacher->assignRole('homeroom_teacher');
    ClassStaff::factory()->homeroom()->create(['user_id' => $teacher->id, 'class_id' => $mine['class']->id]);
    $this->actingAs($teacher);

    expect(lastNames($this->get(route('students.index'))))->toBe(['Mine']);
    expect(lastNames($this->get(route('students.index', ['class_id' => $other['class']->id]))))->toBe([]);
    expect(lastNames($this->get(route('students.index', ['section_id' => $other['section']->id]))))->toBe([]);
    expect(lastNames($this->get(route('students.index', ['sort' => 'class']))))->toBe(['Mine']);
});

test('the class filter options never list classes outside the viewer scope', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $mine = listClass();
    $other = listClass();
    $teacher = User::factory()->create();
    $teacher->assignRole('homeroom_teacher');
    ClassStaff::factory()->homeroom()->create(['user_id' => $teacher->id, 'class_id' => $mine['class']->id]);
    Permission::firstOrCreate(['name' => 'students.view']);

    $response = $this->actingAs($teacher)->get(route('students.index'));

    $ids = collect(listProps($response)['classes'])->pluck('id')->all();
    // Known gap (reported, not changed here): class-staff teachers have no scoped section, so the list is empty for them.
    expect($ids)->not->toContain($other['class']->id);
});

test('status counts cover the search and class scope, whatever the status filter', function () {
    $ctx = listClass();
    listStudent($ctx, 'Alpha');
    listStudent($ctx, 'Bravo');
    listStudent($ctx, 'Charlie', 'Ann', ['status' => 'left']);

    $this->actingAs(listAdmin())
        ->get(route('students.index', ['status' => 'left']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('counts.all', 3)
            ->where('counts.active', 2)
            ->where('counts.left', 1)
            ->has('students.data', 1));
});

test('status counts follow the search term', function () {
    $ctx = listClass();
    listStudent($ctx, 'Alpha');
    listStudent($ctx, 'Bravo', 'Ann', ['status' => 'left']);

    $this->actingAs(listAdmin())
        ->get(route('students.index', ['search' => 'Bravo']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('counts.all', 1)
            ->where('counts.active', 0)
            ->where('counts.left', 1));
});
