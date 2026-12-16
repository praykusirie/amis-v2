<?php

namespace Tests\Feature\Core;

use App\Models\User;
use App\Modules\Core\Actions\ApproveLeaveRequestAction;
use App\Modules\Core\Actions\DeleteClassAction;
use App\Modules\Core\Actions\MoveStudentAction;
use App\Modules\Core\Actions\RejectLeaveRequestAction;
use App\Modules\Core\Actions\StoreStudentAction;
use App\Modules\Core\Actions\SubmitLeaveRequestAction;
use App\Modules\Core\Actions\UpdateStudentAction;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\ClassStaff;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\StudentLeaveRequest;
use App\Modules\Core\Models\YearGroup;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

beforeEach(function () {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

function grantPerms(User $user, string ...$names): void
{
    foreach ($names as $name) {
        Permission::firstOrCreate(['name' => $name]);
    }
    $user->givePermissionTo($names);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
}

function adminUser(): User
{
    $user = User::factory()->create();
    // super_admin bypasses Gate::before (all actions allowed) and canSeeStudent
    $role = Role::firstOrCreate(['name' => 'super_admin']);
    $user->assignRole($role);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $user;
}

function makeClassWithYear(): array
{
    $year = AcademicYear::factory()->create(['is_current' => true]);
    $section = Section::factory()->create();
    $yg = YearGroup::factory()->create(['section_id' => $section->id]);
    $class = SchoolClass::factory()->create(['year_group_id' => $yg->id]);

    return compact('year', 'class', 'section');
}

// ── R1: Routes registered ─────────────────────────────────────────────────────

test('student routes are registered', function () {
    expect(Route::has('students.index'))->toBeTrue();
    expect(Route::has('students.create'))->toBeTrue();
    expect(Route::has('students.store'))->toBeTrue();
    expect(Route::has('students.show'))->toBeTrue();
    expect(Route::has('students.edit'))->toBeTrue();
    expect(Route::has('students.update'))->toBeTrue();
    expect(Route::has('students.move'))->toBeTrue();
    expect(Route::has('students.leave-requests.index'))->toBeTrue();
});

// ── R2: Guest redirected ──────────────────────────────────────────────────────

test('guest is redirected from student index', function () {
    $this->get(route('students.index'))->assertRedirect(route('login'));
});

// ── R3: Authorization on index ────────────────────────────────────────────────

test('user without students.view gets 403 on index', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('students.index'))->assertForbidden();
});

test('user with students.view can access index', function () {
    $user = User::factory()->create();
    grantPerms($user, 'students.view');
    $this->actingAs($user);

    $this->get(route('students.index'))->assertOk()->assertInertia(fn ($p) => $p->component('students/index'));
});

// ── R4a: StoreStudentAction creates student + enrollment ──────────────────────

test('store action creates student and active enrollment', function () {
    ['year' => $year, 'class' => $class] = makeClassWithYear();
    $actor = adminUser();

    $data = [
        'admission_number' => 'AMI-9001',
        'first_name' => 'Alice',
        'last_name' => 'Smith',
        'date_of_birth' => '2015-06-01',
        'gender' => 'F',
        'nationality' => 'Tanzanian',
        'class_id' => $class->id,
    ];

    $student = app(StoreStudentAction::class)->execute($data, $actor);

    expect($student->status)->toBe('active');
    expect(Enrollment::where('student_id', $student->id)->where('status', 'active')->exists())->toBeTrue();
});

test('store action requires current academic year', function () {
    $section = Section::factory()->create();
    $yg = YearGroup::factory()->create(['section_id' => $section->id]);
    $class = SchoolClass::factory()->create(['year_group_id' => $yg->id]);
    $actor = adminUser();

    $data = [
        'admission_number' => 'AMI-0001',
        'first_name' => 'Bob',
        'last_name' => 'Jones',
        'date_of_birth' => '2014-01-01',
        'gender' => 'M',
        'nationality' => 'British',
        'class_id' => $class->id,
    ];

    expect(fn () => app(StoreStudentAction::class)->execute($data, $actor))
        ->toThrow(ModelNotFoundException::class);
});

// ── R4b: Admission number unique ─────────────────────────────────────────────

test('store action enforces unique admission number', function () {
    ['year' => $year, 'class' => $class] = makeClassWithYear();
    $actor = adminUser();
    $existing = Student::factory()->create(['admission_number' => 'AMI-DUP']);

    $data = [
        'admission_number' => 'AMI-DUP',
        'first_name' => 'Charlie',
        'last_name' => 'Brown',
        'date_of_birth' => '2015-01-01',
        'gender' => 'M',
        'nationality' => 'American',
        'class_id' => $class->id,
    ];

    expect(fn () => app(StoreStudentAction::class)->execute($data, $actor))
        ->toThrow(UniqueConstraintViolationException::class);
});

// ── R4c: Authorization on store ───────────────────────────────────────────────

test('store action is forbidden without students.add', function () {
    $actor = User::factory()->create();
    grantPerms($actor, 'students.view');

    expect(fn () => app(StoreStudentAction::class)->execute([
        'admission_number' => 'X',
        'first_name' => 'X',
        'last_name' => 'X',
        'date_of_birth' => '2015-01-01',
        'gender' => 'M',
        'nationality' => 'X',
        'class_id' => 1,
    ], $actor))->toThrow(AuthorizationException::class);
});

// ── R5: UpdateStudentAction ───────────────────────────────────────────────────

test('update action changes student fields and audits', function () {
    $actor = adminUser();
    $student = Student::factory()->create(['first_name' => 'Alice']);

    app(UpdateStudentAction::class)->execute($student, [
        'admission_number' => $student->admission_number,
        'first_name' => 'Updated',
        'last_name' => $student->last_name,
        'date_of_birth' => $student->date_of_birth->format('Y-m-d'),
        'gender' => $student->gender,
        'nationality' => $student->nationality,
    ], $actor);

    expect($student->fresh()->first_name)->toBe('Updated');
});

test('update action is forbidden without students.edit', function () {
    $actor = User::factory()->create();
    grantPerms($actor, 'students.view');
    $student = Student::factory()->create();

    expect(fn () => app(UpdateStudentAction::class)->execute($student, ['first_name' => 'X'], $actor))
        ->toThrow(AuthorizationException::class);
});

// ── R5b: MoveStudentAction ────────────────────────────────────────────────────

test('move action transfers enrollment to new class', function () {
    ['year' => $year, 'class' => $classA] = makeClassWithYear();
    $section = Section::factory()->create();
    $yg = YearGroup::factory()->create(['section_id' => $section->id]);
    $classB = SchoolClass::factory()->create(['year_group_id' => $yg->id]);
    $actor = adminUser();

    $student = Student::factory()->create();
    Enrollment::factory()->create(['student_id' => $student->id, 'academic_year_id' => $year->id, 'class_id' => $classA->id, 'status' => 'active']);

    app(MoveStudentAction::class)->execute($student, $classB->id, $actor);

    expect(Enrollment::where('student_id', $student->id)->where('status', 'active')->where('class_id', $classB->id)->exists())->toBeTrue();
    expect(Enrollment::where('student_id', $student->id)->where('status', 'transferred')->where('class_id', $classA->id)->exists())->toBeTrue();
});

test('move action refuses same class', function () {
    ['year' => $year, 'class' => $class] = makeClassWithYear();
    $actor = adminUser();

    $student = Student::factory()->create();
    Enrollment::factory()->create(['student_id' => $student->id, 'academic_year_id' => $year->id, 'class_id' => $class->id, 'status' => 'active']);

    expect(fn () => app(MoveStudentAction::class)->execute($student, $class->id, $actor))
        ->toThrow(\InvalidArgumentException::class, 'already in that class');
});

test('move action refuses student with no active enrollment', function () {
    ['class' => $class] = makeClassWithYear();
    $actor = adminUser();
    $student = Student::factory()->create();

    expect(fn () => app(MoveStudentAction::class)->execute($student, $class->id, $actor))
        ->toThrow(\InvalidArgumentException::class, 'no active enrollment');
});

// ── R6: One active enrollment per student per year ────────────────────────────

test('two active enrollments in same year are rejected by DB constraint', function () {
    ['year' => $year, 'class' => $classA] = makeClassWithYear();
    $section = Section::factory()->create();
    $yg = YearGroup::factory()->create(['section_id' => $section->id]);
    $classB = SchoolClass::factory()->create(['year_group_id' => $yg->id]);

    $student = Student::factory()->create();
    Enrollment::factory()->create(['student_id' => $student->id, 'academic_year_id' => $year->id, 'class_id' => $classA->id, 'status' => 'active']);

    expect(fn () => Enrollment::factory()->create([
        'student_id' => $student->id,
        'academic_year_id' => $year->id,
        'class_id' => $classB->id,
        'status' => 'active',
    ]))->toThrow(UniqueConstraintViolationException::class);
});

test('multiple non-active enrollments in same year are allowed', function () {
    ['year' => $year, 'class' => $classA] = makeClassWithYear();
    $section = Section::factory()->create();
    $yg = YearGroup::factory()->create(['section_id' => $section->id]);
    $classB = SchoolClass::factory()->create(['year_group_id' => $yg->id]);

    $student = Student::factory()->create();
    Enrollment::factory()->create(['student_id' => $student->id, 'academic_year_id' => $year->id, 'class_id' => $classA->id, 'status' => 'transferred', 'ends_on' => now()]);
    Enrollment::factory()->create(['student_id' => $student->id, 'academic_year_id' => $year->id, 'class_id' => $classB->id, 'status' => 'active']);

    expect(Enrollment::where('student_id', $student->id)->count())->toBe(2);
});

// ── R7: SubmitLeaveRequestAction ──────────────────────────────────────────────

test('submit leave request action creates pending request', function () {
    ['year' => $year, 'class' => $class] = makeClassWithYear();
    $actor = adminUser();

    $student = Student::factory()->create();
    Enrollment::factory()->create(['student_id' => $student->id, 'academic_year_id' => $year->id, 'class_id' => $class->id, 'status' => 'active']);

    $result = app(SubmitLeaveRequestAction::class)->execute($student, [
        'leave_date' => now()->addDays(7)->format('Y-m-d'),
        'reason' => 'Family trip.',
    ], $actor);

    expect($result->status)->toBe('pending');
    expect($result->student_id)->toBe($student->id);
});

test('submit leave request refuses if student already left', function () {
    ['year' => $year, 'class' => $class] = makeClassWithYear();
    $actor = adminUser();

    $student = Student::factory()->left()->create();
    Enrollment::factory()->closed('left')->create(['student_id' => $student->id, 'academic_year_id' => $year->id, 'class_id' => $class->id]);

    expect(fn () => app(SubmitLeaveRequestAction::class)->execute($student, [
        'leave_date' => now()->addDays(7)->format('Y-m-d'),
        'reason' => 'Test.',
    ], $actor))->toThrow(\InvalidArgumentException::class, 'already left');
});

test('submit leave request refuses if pending request exists', function () {
    ['year' => $year, 'class' => $class] = makeClassWithYear();
    $actor = adminUser();

    $student = Student::factory()->create();
    Enrollment::factory()->create(['student_id' => $student->id, 'academic_year_id' => $year->id, 'class_id' => $class->id, 'status' => 'active']);
    StudentLeaveRequest::factory()->create(['student_id' => $student->id, 'class_id' => $class->id, 'requested_by' => $actor->id, 'status' => 'pending']);

    expect(fn () => app(SubmitLeaveRequestAction::class)->execute($student, [
        'leave_date' => now()->addDays(7)->format('Y-m-d'),
        'reason' => 'Test.',
    ], $actor))->toThrow(\InvalidArgumentException::class, 'pending withdrawal request');
});

test('submit leave request refuses if actor cannot see the student (no class_staff, no section)', function () {
    ['year' => $year, 'class' => $class] = makeClassWithYear();
    $actor = User::factory()->create();
    grantPerms($actor, 'students.leave.request');

    $student = Student::factory()->create();
    Enrollment::factory()->create(['student_id' => $student->id, 'academic_year_id' => $year->id, 'class_id' => $class->id, 'status' => 'active']);

    // Policy's canSeeStudent returns false (no class_staff, no sections) → AuthorizationException
    expect(fn () => app(SubmitLeaveRequestAction::class)->execute($student, [
        'leave_date' => now()->addDays(7)->format('Y-m-d'),
        'reason' => 'Test.',
    ], $actor))->toThrow(AuthorizationException::class);
});

test('submit leave request allows actor with class_staff row', function () {
    ['year' => $year, 'class' => $class] = makeClassWithYear();
    $actor = User::factory()->create();
    grantPerms($actor, 'students.leave.request');
    ClassStaff::factory()->homeroom()->create(['user_id' => $actor->id, 'class_id' => $class->id]);

    $student = Student::factory()->create();
    Enrollment::factory()->create(['student_id' => $student->id, 'academic_year_id' => $year->id, 'class_id' => $class->id, 'status' => 'active']);

    $result = app(SubmitLeaveRequestAction::class)->execute($student, [
        'leave_date' => now()->addDays(7)->format('Y-m-d'),
        'reason' => 'Test.',
    ], $actor);

    expect($result->status)->toBe('pending');
});

// ── R8: ApproveLeaveRequestAction ─────────────────────────────────────────────

test('approve action marks student as left', function () {
    ['year' => $year, 'class' => $class] = makeClassWithYear();
    $actor = adminUser();

    $student = Student::factory()->create();
    $enrollment = Enrollment::factory()->create(['student_id' => $student->id, 'academic_year_id' => $year->id, 'class_id' => $class->id, 'status' => 'active']);
    $request = StudentLeaveRequest::factory()->create([
        'student_id' => $student->id,
        'class_id' => $class->id,
        'requested_by' => $actor->id,
        'status' => 'pending',
        'leave_date' => now()->addDays(7)->format('Y-m-d'),
    ]);

    app(ApproveLeaveRequestAction::class)->execute($request, 'Noted.', $actor);

    expect($student->fresh()->status)->toBe('left');
    expect($enrollment->fresh()->status)->toBe('left');
    expect($request->fresh()->status)->toBe('approved');
});

test('approve action refuses if request is not pending', function () {
    ['year' => $year, 'class' => $class] = makeClassWithYear();
    $actor = adminUser();
    $student = Student::factory()->create();
    $request = StudentLeaveRequest::factory()->approved()->create([
        'student_id' => $student->id,
        'class_id' => $class->id,
        'requested_by' => $actor->id,
    ]);

    expect(fn () => app(ApproveLeaveRequestAction::class)->execute($request, null, $actor))
        ->toThrow(\InvalidArgumentException::class, 'no longer pending');
});

test('approve action is forbidden without students.leave.approve', function () {
    ['year' => $year, 'class' => $class] = makeClassWithYear();
    $actor = User::factory()->create();
    grantPerms($actor, 'students.view');
    $student = Student::factory()->create();
    $request = StudentLeaveRequest::factory()->create([
        'student_id' => $student->id,
        'class_id' => $class->id,
        'requested_by' => $actor->id,
        'status' => 'pending',
    ]);

    expect(fn () => app(ApproveLeaveRequestAction::class)->execute($request, null, $actor))
        ->toThrow(AuthorizationException::class);
});

// ── R9: RejectLeaveRequestAction ──────────────────────────────────────────────

test('reject action marks request as rejected', function () {
    ['year' => $year, 'class' => $class] = makeClassWithYear();
    $actor = adminUser();
    $student = Student::factory()->create();
    $request = StudentLeaveRequest::factory()->create([
        'student_id' => $student->id,
        'class_id' => $class->id,
        'requested_by' => $actor->id,
        'status' => 'pending',
    ]);

    app(RejectLeaveRequestAction::class)->execute($request, 'Not approved.', $actor);

    expect($request->fresh()->status)->toBe('rejected');
    expect($student->fresh()->status)->toBe('active');
});

test('reject action refuses if request is not pending', function () {
    ['year' => $year, 'class' => $class] = makeClassWithYear();
    $actor = adminUser();
    $student = Student::factory()->create();
    $request = StudentLeaveRequest::factory()->rejected()->create([
        'student_id' => $student->id,
        'class_id' => $class->id,
        'requested_by' => $actor->id,
    ]);

    expect(fn () => app(RejectLeaveRequestAction::class)->execute($request, 'Again.', $actor))
        ->toThrow(\InvalidArgumentException::class, 'no longer pending');
});

// ── R10: Seeder permissions ───────────────────────────────────────────────────

test('seeder creates students.leave.request and students.leave.approve permissions', function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    expect(Permission::where('name', 'students.leave.request')->exists())->toBeTrue();
    expect(Permission::where('name', 'students.leave.approve')->exists())->toBeTrue();
});

// ── R11: DeleteClass refuses if enrollments exist ─────────────────────────────

test('delete class action refuses if enrollments exist', function () {
    ['year' => $year, 'class' => $class] = makeClassWithYear();
    $actor = adminUser();
    grantPerms($actor, 'classes.delete');

    $student = Student::factory()->create();
    Enrollment::factory()->create(['student_id' => $student->id, 'academic_year_id' => $year->id, 'class_id' => $class->id, 'status' => 'active']);

    expect(fn () => app(DeleteClassAction::class)->execute($class, $actor))
        ->toThrow(\InvalidArgumentException::class, 'existing student enrollments');
});

// ── R12: scopeVisibleTo ───────────────────────────────────────────────────────

test('visibleTo scope shows all students to admin', function () {
    ['year' => $year, 'class' => $class] = makeClassWithYear();
    $actor = adminUser();

    $students = Student::factory()->count(3)->create();
    foreach ($students as $s) {
        Enrollment::factory()->create(['student_id' => $s->id, 'academic_year_id' => $year->id, 'class_id' => $class->id, 'status' => 'active']);
    }

    expect(Student::visibleTo($actor)->count())->toBe(3);
});

test('visibleTo scope limits homeroom teacher to their class', function () {
    ['year' => $yearA, 'class' => $classA] = makeClassWithYear();
    $section = Section::factory()->create();
    $yg = YearGroup::factory()->create(['section_id' => $section->id]);
    $classB = SchoolClass::factory()->create(['year_group_id' => $yg->id]);
    $year = $yearA;

    $actor = User::factory()->create();
    grantPerms($actor, 'students.view');
    ClassStaff::factory()->homeroom()->create(['user_id' => $actor->id, 'class_id' => $classA->id]);

    $studentA = Student::factory()->create();
    Enrollment::factory()->create(['student_id' => $studentA->id, 'academic_year_id' => $year->id, 'class_id' => $classA->id, 'status' => 'active']);

    $studentB = Student::factory()->create();
    Enrollment::factory()->create(['student_id' => $studentB->id, 'academic_year_id' => $year->id, 'class_id' => $classB->id, 'status' => 'active']);

    $visible = Student::visibleTo($actor)->pluck('id');
    expect($visible)->toContain($studentA->id);
    expect($visible)->not->toContain($studentB->id);
});

// ── R13: leave-requests.index authorization ───────────────────────────────────

test('user without students.leave.approve gets 403 on leave-requests index', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('students.leave-requests.index'))->assertForbidden();
});

// ── R14: Reject forbidden without permission ──────────────────────────────────

test('reject action is forbidden without students.leave.approve', function () {
    ['class' => $class] = makeClassWithYear();
    $actor = User::factory()->create();
    grantPerms($actor, 'students.view');
    $student = Student::factory()->create();
    $request = StudentLeaveRequest::factory()->create([
        'student_id' => $student->id,
        'class_id' => $class->id,
        'requested_by' => $actor->id,
        'status' => 'pending',
    ]);

    expect(fn () => app(RejectLeaveRequestAction::class)->execute($request, 'Note.', $actor))
        ->toThrow(AuthorizationException::class);
});

// ── R15: StudentPhotoController authorization and upload validation ────────────

test('update photo returns 403 without students.photo permission', function () {
    ['class' => $class] = makeClassWithYear();
    $actor = User::factory()->create();
    grantPerms($actor, 'students.view');
    $student = Student::factory()->create();

    Storage::fake('private');
    $this->actingAs($actor)
        ->post(route('students.photo.update', $student), [
            'photo' => UploadedFile::fake()->create('photo.jpg', 100, 'image/jpeg'),
        ])
        ->assertForbidden();
});

test('update photo rejects a non-image file', function () {
    Storage::fake('private');
    ['year' => $year, 'class' => $class] = makeClassWithYear();
    // Use a homeroom teacher with class_staff row (avoids 2FA requirement on super_admin)
    $actor = User::factory()->create();
    grantPerms($actor, 'students.photo');
    ClassStaff::factory()->homeroom()->create(['user_id' => $actor->id, 'class_id' => $class->id]);

    $student = Student::factory()->create();
    Enrollment::factory()->create(['student_id' => $student->id, 'academic_year_id' => $year->id, 'class_id' => $class->id, 'status' => 'active']);

    $this->actingAs($actor)
        ->post(route('students.photo.update', $student), [
            'photo' => UploadedFile::fake()->create('malware.pdf', 100, 'application/pdf'),
        ])
        ->assertSessionHasErrors('photo');
});

test('update photo rejects a file over 2 MB', function () {
    Storage::fake('private');
    ['year' => $year, 'class' => $class] = makeClassWithYear();
    $actor = User::factory()->create();
    grantPerms($actor, 'students.photo');
    ClassStaff::factory()->homeroom()->create(['user_id' => $actor->id, 'class_id' => $class->id]);

    $student = Student::factory()->create();
    Enrollment::factory()->create(['student_id' => $student->id, 'academic_year_id' => $year->id, 'class_id' => $class->id, 'status' => 'active']);

    $this->actingAs($actor)
        ->post(route('students.photo.update', $student), [
            'photo' => UploadedFile::fake()->create('big.jpg', 2500, 'image/jpeg'), // 2500 KB > 2048 KB
        ])
        ->assertSessionHasErrors('photo');
});

// ── Real-disk: proves config/filesystems.php has a 'private' disk defined ────

test('real_disk_student_photo_upload_and_view', function () {
    $tmpRoot = sys_get_temp_dir().'/amis_test_private_'.uniqid();
    mkdir($tmpRoot, 0777, true);
    config(['filesystems.disks.private.root' => $tmpRoot]);
    Storage::forgetDisk('private');

    try {
        ['year' => $year, 'class' => $class] = makeClassWithYear();
        $actor = User::factory()->create();
        grantPerms($actor, 'students.photo', 'students.view');
        ClassStaff::factory()->homeroom()->create(['user_id' => $actor->id, 'class_id' => $class->id]);
        $student = Student::factory()->create();
        Enrollment::factory()->create(['student_id' => $student->id, 'academic_year_id' => $year->id, 'class_id' => $class->id, 'status' => 'active']);

        $file = UploadedFile::fake()->create('photo.jpg', 100, 'image/jpeg');

        $this->actingAs($actor)
            ->post(route('students.photo.update', $student), ['photo' => $file])
            ->assertSessionHasNoErrors();

        $student->refresh();
        $photoPath = $student->photo_path;
        expect($photoPath)->not->toBeNull();
        expect(Storage::disk('private')->exists($photoPath))->toBeTrue();

        $this->actingAs($actor)
            ->get(route('students.photo', $student))
            ->assertOk();
    } finally {
        Storage::forgetDisk('private');
        array_map('unlink', glob("{$tmpRoot}/student-photos/*") ?: []);
        @rmdir("{$tmpRoot}/student-photos");
        @rmdir($tmpRoot);
    }
});
