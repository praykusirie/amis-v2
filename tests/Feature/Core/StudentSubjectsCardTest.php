<?php

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\ClassStaff;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\StudentSubject;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\YearGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

beforeEach(fn () => app(PermissionRegistrar::class)->forgetCachedPermissions());

function cardViewer(string ...$perms): User
{
    $user = User::factory()->create();
    foreach ($perms as $p) {
        Permission::firstOrCreate(['name' => $p]);
    }
    $user->givePermissionTo($perms);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $user;
}

function cardAdmin(): User
{
    $user = User::factory()->create(['two_factor_secret' => 'x', 'two_factor_confirmed_at' => now()]);
    $user->assignRole(Role::firstOrCreate(['name' => 'super_admin']));
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $user;
}

/** @return array{student: Student, class: SchoolClass, year: AcademicYear} */
function cardStudentIn(string $sectionCode): array
{
    $year = AcademicYear::factory()->create(['is_current' => true]);
    $section = Section::factory()->create(['code' => $sectionCode, 'name' => ucfirst($sectionCode)]);
    $class = SchoolClass::factory()->create(['year_group_id' => YearGroup::factory()->create(['section_id' => $section->id])->id]);
    $student = Student::factory()->create();
    Enrollment::factory()->create(['student_id' => $student->id, 'class_id' => $class->id, 'academic_year_id' => $year->id, 'status' => 'active']);

    return compact('student', 'class', 'year');
}

function cardElect(array $ctx, int $n = 1): void
{
    Subject::factory()->count($n)->create(['is_optional' => true, 'section_id' => $ctx['class']->yearGroup->section_id])
        ->each(fn ($s) => StudentSubject::factory()->create([
            'student_id' => $ctx['student']->id, 'subject_id' => $s->id, 'class_id' => $ctx['class']->id, 'academic_year_id' => $ctx['year']->id,
        ]));
}

test('igcse student shows elected subjects to a viewer', function () {
    $ctx = cardStudentIn('igcse');
    cardElect($ctx, 2);
    $this->actingAs(cardAdmin());

    $this->get(route('students.show', $ctx['student']))->assertOk()->assertInertia(fn ($p) => $p
        ->where('subjectsCard.mode', 'elected')
        ->has('subjectsCard.subjects', 2)
        ->has('subjectsCard.subjects.0', fn ($s) => $s->hasAll(['id', 'subject', 'class', 'assigned_by', 'assigned_at'])));
});

test('igcse student with no electives shows an empty elected list', function () {
    $ctx = cardStudentIn('a_level');
    $this->actingAs(cardAdmin());

    $this->get(route('students.show', $ctx['student']))->assertInertia(fn ($p) => $p
        ->where('subjectsCard.mode', 'elected')->has('subjectsCard.subjects', 0));
});

test('non igcse student takes all subjects of the class', function () {
    $ctx = cardStudentIn('primary');
    cardElect($ctx); // stray data must not change the rule: stage decides
    $this->actingAs(cardAdmin());

    $this->get(route('students.show', $ctx['student']))->assertInertia(fn ($p) => $p
        ->where('subjectsCard.mode', 'all')->has('subjectsCard.subjects', 0));
});

test('viewer outside the section cannot open the profile so sees no subjects', function () {
    $ctx = cardStudentIn('igcse');
    cardElect($ctx);
    $other = cardStudentIn('primary');
    $viewer = cardViewer('students.view');
    ClassStaff::factory()->homeroom()->create(['user_id' => $viewer->id, 'class_id' => $other['class']->id]);
    $this->actingAs($viewer);

    $this->get(route('students.show', $ctx['student']))->assertForbidden();
});

test('assign link flag follows students.subject_assign and class access', function () {
    $ctx = cardStudentIn('igcse');
    $this->actingAs(cardAdmin());
    $this->get(route('students.show', $ctx['student']))->assertInertia(fn ($p) => $p->where('subjectsCard.assign_url', route('student-subjects.show', $ctx['class'])));

    $viewer = cardViewer('students.view');
    ClassStaff::factory()->homeroom()->create(['user_id' => $viewer->id, 'class_id' => $ctx['class']->id]);
    $this->actingAs($viewer);
    $this->get(route('students.show', $ctx['student']))->assertInertia(fn ($p) => $p->where('subjectsCard.assign_url', null));
});

test('subjects add no queries per subject', function () {
    $ctx = cardStudentIn('igcse');
    $this->actingAs(cardAdmin());
    $count = function () use ($ctx): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('students.show', $ctx['student']))->assertOk();

        return count(DB::getQueryLog());
    };

    cardElect($ctx, 1);
    $count(); // warm-up: first request primes caches
    $one = $count();
    cardElect($ctx, 6);
    expect($count())->toBe($one);
});

test('saving a student keeps their subjects', function () {
    $ctx = cardStudentIn('igcse');
    cardElect($ctx, 2);
    $this->actingAs(cardAdmin());

    $this->patch(route('students.update', $ctx['student']), [
        'first_name' => 'Renamed', 'last_name' => $ctx['student']->last_name, 'date_of_birth' => $ctx['student']->date_of_birth?->format('Y-m-d'),
        'gender' => $ctx['student']->gender,
    ]);

    expect(StudentSubject::where('student_id', $ctx['student']->id)->count())->toBe(2);
});
