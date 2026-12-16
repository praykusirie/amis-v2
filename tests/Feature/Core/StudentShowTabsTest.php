<?php

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\ClassStaff;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\StudentLeaveRequest;
use App\Modules\Identity\Models\Guardian;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

beforeEach(fn () => app(PermissionRegistrar::class)->forgetCachedPermissions());

function tabsAdmin(): User
{
    $user = User::factory()->create(['two_factor_secret' => 'x', 'two_factor_confirmed_at' => now()]);
    $user->assignRole(Role::firstOrCreate(['name' => 'super_admin']));
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $user;
}

function tabsStudent(): Student
{
    $class = SchoolClass::factory()->create();
    $student = Student::factory()->create();
    Enrollment::factory()->create([
        'student_id' => $student->id, 'class_id' => $class->id,
        'academic_year_id' => AcademicYear::factory()->create(['is_current' => true])->id, 'status' => 'active',
    ]);

    return $student;
}

test('show carries every prop the four tabs need', function () {
    $student = tabsStudent();
    $student->guardians()->attach(Guardian::factory()->create()->id, ['relation' => 'Mother', 'is_primary' => true, 'receive_reports' => true]);
    StudentLeaveRequest::factory()->create(['student_id' => $student->id, 'class_id' => $student->enrollments->first()->class_id]);
    $this->actingAs(tabsAdmin());

    $this->get(route('students.show', $student))->assertOk()->assertInertia(fn ($p) => $p
        ->component('students/show')
        ->has('student.enrollments', 1)
        ->has('student.enrollments.0.academic_year')
        ->has('student.enrollments.0.school_class')
        ->has('student.guardians', 1)
        ->has('student.guardians.0.pivot')
        ->has('student.leave_requests', 1)
        ->has('student.leave_requests.0', fn ($l) => $l->has('review_note')->has('requester')->has('reviewer')->etc())
        ->has('student.siblings')
        ->where('canManageGuardians', true)
        ->where('canEdit', true));
});

test('viewer without guardians.manage gets canManageGuardians false', function () {
    $student = tabsStudent();
    Permission::firstOrCreate(['name' => 'students.view']);
    $viewer = User::factory()->create();
    $viewer->givePermissionTo('students.view');
    ClassStaff::factory()->homeroom()->create(['user_id' => $viewer->id, 'class_id' => $student->enrollments->first()->class_id]);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $this->actingAs($viewer)->get(route('students.show', $student))->assertOk()->assertInertia(fn ($p) => $p
        ->where('canManageGuardians', false)->where('canEdit', false));
});

test('viewer outside the student scope still gets 403', function () {
    $student = tabsStudent();
    Permission::firstOrCreate(['name' => 'students.view']);
    $viewer = User::factory()->create();
    $viewer->givePermissionTo('students.view');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $this->actingAs($viewer)->get(route('students.show', $student))->assertForbidden();
});

test('query count stays flat with 1 versus 10 enrolments, guardians and leave requests', function () {
    $student = tabsStudent();
    $this->actingAs(tabsAdmin());
    $count = function () use ($student): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('students.show', $student))->assertOk();

        return count(DB::getQueryLog());
    };
    $more = function (int $n) use ($student): void {
        $class = $student->enrollments->first()->class_id;
        for ($i = 0; $i < $n; $i++) {
            Enrollment::factory()->create([
                'student_id' => $student->id, 'class_id' => $class,
                'academic_year_id' => AcademicYear::factory()->create()->id, 'status' => 'promoted',
            ]);
            $student->guardians()->attach(Guardian::factory()->create()->id, ['relation' => 'Aunt', 'is_primary' => false, 'receive_reports' => true]);
            StudentLeaveRequest::factory()->create(['student_id' => $student->id, 'class_id' => $class]);
        }
    };

    $more(1);
    $count(); // warm-up
    $one = $count();
    $more(9);
    expect($count())->toBe($one);
});

function tabsStudentWithNote(): Student
{
    $student = tabsStudent();
    StudentLeaveRequest::factory()->create([
        'student_id' => $student->id, 'class_id' => $student->enrollments->first()->class_id,
        'status' => 'rejected', 'review_note' => 'Exam week, not approved',
    ]);

    return $student;
}

test('admin gets the leave review note and canReviewLeave', function () {
    $student = tabsStudentWithNote();

    $this->actingAs(tabsAdmin())->get(route('students.show', $student))->assertInertia(fn ($p) => $p
        ->where('canReviewLeave', true)
        ->where('student.leave_requests.0.review_note', 'Exam week, not approved'));
});

test('homeroom teacher and accountant never receive the review note', function () {
    $student = tabsStudentWithNote();
    Permission::firstOrCreate(['name' => 'students.view']);

    $teacher = User::factory()->create();
    $teacher->givePermissionTo('students.view');
    ClassStaff::factory()->homeroom()->create(['user_id' => $teacher->id, 'class_id' => $student->enrollments->first()->class_id]);

    $accountant = User::factory()->create();
    $accountant->assignRole(Role::firstOrCreate(['name' => 'accountant']));
    $accountant->givePermissionTo('students.view');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    foreach ([$teacher, $accountant] as $viewer) {
        $response = $this->actingAs($viewer)->get(route('students.show', $student))->assertOk();
        $response->assertInertia(fn ($p) => $p
            ->where('canReviewLeave', false)
            ->has('student.leave_requests.0', fn ($l) => $l->missing('review_note')->has('status')->has('reviewer')->etc()));
        expect($response->getContent())->not->toContain('Exam week, not approved');
    }
});
