<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\ClassStaff;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\YearGroup;
use App\Modules\Identity\Models\Guardian;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

beforeEach(function () {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

// ── helpers ───────────────────────────────────────────────────────────────────

function guardianGrant(User $user, string ...$names): void
{
    foreach ($names as $name) {
        Permission::firstOrCreate(['name' => $name]);
    }
    $user->givePermissionTo($names);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
}

function superAdmin(): User
{
    $user = User::factory()->create([
        'two_factor_secret' => 'test-secret',
        'two_factor_confirmed_at' => now(),
    ]);
    $role = Role::firstOrCreate(['name' => 'super_admin']);
    $user->assignRole($role);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $user;
}

function managerUser(): User
{
    $user = User::factory()->create();
    $role = Role::firstOrCreate(['name' => 'admission_officer']);
    $user->assignRole($role);
    guardianGrant($user, 'guardians.manage', 'guardians.view', 'students.view');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $user;
}

function viewerUser(): User
{
    $user = User::factory()->create();
    guardianGrant($user, 'guardians.view', 'students.view');

    return $user;
}

/** @return array{year: AcademicYear, class: SchoolClass, section: Section} */
function makeGuardianClassWithYear(): array
{
    $year = AcademicYear::factory()->create(['is_current' => true]);
    $section = Section::factory()->create();
    $yg = YearGroup::factory()->create(['section_id' => $section->id]);
    $class = SchoolClass::factory()->create(['year_group_id' => $yg->id]);

    return compact('year', 'class', 'section');
}

function enrollStudent(Student $student, SchoolClass $class, AcademicYear $year): Enrollment
{
    return Enrollment::factory()->create([
        'student_id' => $student->id,
        'class_id' => $class->id,
        'academic_year_id' => $year->id,
        'status' => 'active',
    ]);
}

// ── R9: routes registered ─────────────────────────────────────────────────────

test('guardian routes are registered', function () {
    expect(Route::has('guardians.store'))->toBeTrue();
    expect(Route::has('guardians.edit'))->toBeTrue();
    expect(Route::has('guardians.update'))->toBeTrue();
    expect(Route::has('students.guardians.search'))->toBeTrue();
    expect(Route::has('students.guardians.link'))->toBeTrue();
    expect(Route::has('students.guardians.unlink'))->toBeTrue();
});

// ── R13b: guardians.view exact role list ─────────────────────────────────────

test('guardians.view is assigned to the exact role list', function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    $expected = [
        'super_admin', 'admin',
        'head_of_primary', 'head_of_secondary',
        'deputy_lower_secondary', 'deputy_upper_secondary',
        'homeroom_teacher', 'assistant_teacher',
        'admission_officer', 'accountant',
    ];

    foreach ($expected as $role) {
        expect(Role::findByName($role)->hasPermissionTo('guardians.view'))
            ->toBeTrue("Role '{$role}' should have guardians.view");
    }

    // subject_teacher deliberately excluded until 1.6
    expect(Role::findByName('subject_teacher')->hasPermissionTo('guardians.view'))->toBeFalse();
    // parent never gets it
    expect(Role::findByName('parent')->hasPermissionTo('guardians.view'))->toBeFalse();
});

// ── R13c: guardians.manage exact role list ────────────────────────────────────

test('guardians.manage is assigned to the exact role list', function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    $expected = [
        'super_admin', 'admin',
        'head_of_primary', 'head_of_secondary',
        'deputy_lower_secondary', 'deputy_upper_secondary',
        'admission_officer',
    ];

    foreach ($expected as $role) {
        expect(Role::findByName($role)->hasPermissionTo('guardians.manage'))
            ->toBeTrue("Role '{$role}' should have guardians.manage");
    }

    // must NOT have manage
    foreach (['homeroom_teacher', 'assistant_teacher', 'subject_teacher', 'parent', 'exam_reviewer', 'print_coordinator', 'accountant'] as $role) {
        expect(Role::findByName($role)->hasPermissionTo('guardians.manage'))
            ->toBeFalse("Role '{$role}' should NOT have guardians.manage");
    }
});

// ── R9d / R11a: store with match returns Inertia redirect with flash ──────────

test('store returns redirect with guardian_match flash when phone matches existing', function () {
    Guardian::factory()->create(['phone' => '0712345678', 'phone_e164' => '+255712345678']);
    $actor = managerUser();

    $response = $this->actingAs($actor)->post('/guardians', [
        'full_name' => 'Jane Doe',
        'phone' => '0712345678',
        'preferred_channel' => 'sms',
    ]);

    $response->assertRedirect();
    $response->assertSessionHasErrors('match');
    expect(session('guardian_match'))->toHaveKey('id');
    expect(Guardian::count())->toBe(1); // no second guardian created
});

test('the match warning says when the existing guardian can already sign in', function () {
    $existing = Guardian::factory()->create(['phone' => '0712345678', 'phone_e164' => '+255712345678']);
    $actor = managerUser();
    $body = ['full_name' => 'Jane Doe', 'phone' => '0712345678', 'preferred_channel' => 'sms'];

    $this->actingAs($actor)->post('/guardians', $body);
    expect(session('guardian_match')['can_sign_in'])->toBeFalse();

    $existing->update(['user_id' => User::factory()->create()->id]);
    $this->actingAs($actor)->post('/guardians', $body);
    expect(session('guardian_match')['can_sign_in'])->toBeTrue();
});

// ── R11b: confirm_match_id bypasses duplicate check ──────────────────────────

test('store with confirm_match_id creates guardian despite matching phone', function () {
    $existing = Guardian::factory()->create(['phone' => '0712345678', 'phone_e164' => '+255712345678']);
    $actor = managerUser();

    $response = $this->actingAs($actor)->post('/guardians', [
        'full_name' => 'Jane Doe',
        'phone' => '0712345678',
        'preferred_channel' => 'sms',
        'confirm_match_id' => $existing->id,
    ]);

    $response->assertRedirect();
    $response->assertSessionHasNoErrors();
    expect(Guardian::count())->toBe(2);
});

// ── R9d: store normalises phone to phone_e164 ─────────────────────────────────

test('store normalises local phone to phone_e164', function () {
    $actor = managerUser();

    $this->actingAs($actor)->post('/guardians', [
        'full_name' => 'Jane Doe',
        'phone' => '0799111222',
        'preferred_channel' => 'sms',
    ])->assertRedirect();

    expect(Guardian::where('phone', '0799111222')->where('phone_e164', '+255799111222')->exists())->toBeTrue();
});

// ── R9: store sets created_by ─────────────────────────────────────────────────

test('store sets created_by to the actor', function () {
    $actor = managerUser();

    $this->actingAs($actor)->post('/guardians', [
        'full_name' => 'Jane Doe',
        'preferred_channel' => 'sms',
    ])->assertRedirect();

    expect(Guardian::first()->created_by)->toBe($actor->id);
});

// ── R13e: guardian creation is audited ────────────────────────────────────────

test('store audits the creation', function () {
    $actor = managerUser();

    $this->actingAs($actor)->post('/guardians', [
        'full_name' => 'Audited Guardian',
        'preferred_channel' => 'sms',
    ])->assertRedirect();

    expect(AuditEvent::where('entity_type', 'guardian')->where('action', 'create')->exists())->toBeTrue();
});

// ── R13d: viewer cannot create ────────────────────────────────────────────────

test('viewer cannot create a guardian', function () {
    $actor = viewerUser();

    $this->actingAs($actor)->post('/guardians', [
        'full_name' => 'Jane Doe',
        'preferred_channel' => 'sms',
    ])->assertForbidden();
});

// ── R14c: link attaches a guardian to a student ───────────────────────────────

test('link attaches a guardian to a student via pivot', function () {
    ['year' => $year, 'class' => $class] = makeGuardianClassWithYear();
    $student = Student::factory()->create();
    enrollStudent($student, $class, $year);
    $guardian = Guardian::factory()->create();
    $actor = managerUser();

    $this->actingAs($actor)->post("/students/{$student->id}/guardians", [
        'guardian_id' => $guardian->id,
        'relation' => 'Mother',
        'is_primary' => true,
        'receive_reports' => true,
    ])->assertRedirect();

    expect($student->guardians()->where('guardian_id', $guardian->id)->exists())->toBeTrue();
});

// ── R13e: link is audited ─────────────────────────────────────────────────────

test('link audits the attachment', function () {
    ['year' => $year, 'class' => $class] = makeGuardianClassWithYear();
    $student = Student::factory()->create();
    enrollStudent($student, $class, $year);
    $guardian = Guardian::factory()->create();
    $actor = managerUser();

    $this->actingAs($actor)->post("/students/{$student->id}/guardians", [
        'guardian_id' => $guardian->id,
        'relation' => 'Father',
        'is_primary' => false,
        'receive_reports' => true,
    ]);

    expect(AuditEvent::where('entity_type', 'guardian_student')->where('action', 'link')->exists())->toBeTrue();
});

// ── R11c: two parents can be linked with different is_primary values ──────────

test('two parents can both be linked to one student', function () {
    ['year' => $year, 'class' => $class] = makeGuardianClassWithYear();
    $student = Student::factory()->create();
    enrollStudent($student, $class, $year);
    $g1 = Guardian::factory()->create();
    $g2 = Guardian::factory()->create();
    $actor = managerUser();

    $this->actingAs($actor)
        ->post("/students/{$student->id}/guardians", ['guardian_id' => $g1->id, 'relation' => 'Father', 'is_primary' => true, 'receive_reports' => true])
        ->assertRedirect();

    $this->actingAs($actor)
        ->post("/students/{$student->id}/guardians", ['guardian_id' => $g2->id, 'relation' => 'Mother', 'is_primary' => false, 'receive_reports' => true])
        ->assertRedirect();

    expect($student->guardians()->count())->toBe(2);
});

// ── R9c: one guardian linked to students in different sections ────────────────

test('one guardian can be linked to students in different sections', function () {
    ['year' => $year, 'class' => $class1] = makeGuardianClassWithYear();
    $section2 = Section::factory()->create();
    $yg2 = YearGroup::factory()->create(['section_id' => $section2->id]);
    $class2 = SchoolClass::factory()->create(['year_group_id' => $yg2->id]);

    $s1 = Student::factory()->create();
    $s2 = Student::factory()->create();
    enrollStudent($s1, $class1, $year);
    enrollStudent($s2, $class2, $year);

    $guardian = Guardian::factory()->create();
    $actor = managerUser();

    $this->actingAs($actor)->post("/students/{$s1->id}/guardians", ['guardian_id' => $guardian->id, 'relation' => 'Mother', 'is_primary' => true, 'receive_reports' => true]);
    $this->actingAs($actor)->post("/students/{$s2->id}/guardians", ['guardian_id' => $guardian->id, 'relation' => 'Mother', 'is_primary' => true, 'receive_reports' => true]);

    expect(Guardian::first()->students()->count())->toBe(2);
});

// ── R12: siblings via shared guardian ────────────────────────────────────────

test('siblings returns students sharing a guardian across sections', function () {
    ['year' => $year, 'class' => $class1] = makeGuardianClassWithYear();
    $section2 = Section::factory()->create();
    $yg2 = YearGroup::factory()->create(['section_id' => $section2->id]);
    $class2 = SchoolClass::factory()->create(['year_group_id' => $yg2->id]);

    $s1 = Student::factory()->create();
    $s2 = Student::factory()->create();
    enrollStudent($s1, $class1, $year);
    enrollStudent($s2, $class2, $year);

    $guardian = Guardian::factory()->create();
    $s1->guardians()->attach($guardian->id, ['relation' => 'Mother', 'is_primary' => true, 'receive_reports' => true]);
    $s2->guardians()->attach($guardian->id, ['relation' => 'Mother', 'is_primary' => true, 'receive_reports' => true]);

    $siblings = $s1->siblings()->get();

    expect($siblings->pluck('id')->contains($s2->id))->toBeTrue();
    expect($siblings->pluck('id')->contains($s1->id))->toBeFalse();
});

// ── unlink ────────────────────────────────────────────────────────────────────

test('unlink detaches a guardian from a student', function () {
    ['year' => $year, 'class' => $class] = makeGuardianClassWithYear();
    $student = Student::factory()->create();
    enrollStudent($student, $class, $year);
    $guardian = Guardian::factory()->create();
    $student->guardians()->attach($guardian->id, ['relation' => 'Mother', 'is_primary' => true, 'receive_reports' => true]);
    $actor = managerUser();

    $this->actingAs($actor)->delete("/students/{$student->id}/guardians/{$guardian->id}")->assertRedirect();

    expect($student->guardians()->where('guardian_id', $guardian->id)->exists())->toBeFalse();
});

// ── R13d: homeroom teacher cannot access guardian of student outside class ────

test('homeroom teacher cannot search guardian for a student outside their class', function () {
    ['year' => $year, 'class' => $class1] = makeGuardianClassWithYear();
    $section2 = Section::factory()->create();
    $yg2 = YearGroup::factory()->create(['section_id' => $section2->id]);
    $class2 = SchoolClass::factory()->create(['year_group_id' => $yg2->id]);

    $outsideStudent = Student::factory()->create();
    enrollStudent($outsideStudent, $class2, $year);

    $teacher = User::factory()->create();
    $homeroomRole = Role::firstOrCreate(['name' => 'homeroom_teacher']);
    $teacher->assignRole($homeroomRole);
    guardianGrant($teacher, 'guardians.view', 'students.view');
    ClassStaff::factory()->create(['user_id' => $teacher->id, 'class_id' => $class1->id, 'role' => 'homeroom']);

    $this->actingAs($teacher)
        ->get("/students/{$outsideStudent->id}/guardians/search?q=Jane")
        ->assertForbidden();
});

// ── R13f: head_of_primary refused on guardian linked to secondary-only student

test('head_of_primary cannot update guardian linked only to secondary student', function () {
    // secondary section
    $secSection = Section::factory()->create(['code' => 'lower_secondary']);
    $yg = YearGroup::factory()->create(['section_id' => $secSection->id]);
    $class = SchoolClass::factory()->create(['year_group_id' => $yg->id]);
    $year = AcademicYear::factory()->create(['is_current' => true]);

    $student = Student::factory()->create();
    enrollStudent($student, $class, $year);

    $guardian = Guardian::factory()->create(['created_by' => null]);
    $student->guardians()->attach($guardian->id, ['relation' => 'Mother', 'is_primary' => true, 'receive_reports' => true]);

    // head_of_primary scoped to primary/early_years only
    $primarySection = Section::factory()->create(['code' => 'primary']);
    $head = User::factory()->create();
    $headRole = Role::firstOrCreate(['name' => 'head_of_primary']);
    $head->assignRole($headRole);
    guardianGrant($head, 'guardians.manage', 'guardians.view');
    $head->sections()->attach($primarySection->id);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $this->actingAs($head)
        ->patch("/guardians/{$guardian->id}", [
            'full_name' => 'Changed Name',
            'preferred_channel' => 'sms',
        ])->assertForbidden();
});

// ── R12/R14: student show page carries guardians and siblings props ───────────

test('student show page carries guardians and siblings props', function () {
    ['year' => $year, 'class' => $class1] = makeGuardianClassWithYear();
    $section2 = Section::factory()->create();
    $yg2 = YearGroup::factory()->create(['section_id' => $section2->id]);
    $class2 = SchoolClass::factory()->create(['year_group_id' => $yg2->id]);

    $s1 = Student::factory()->create();
    $s2 = Student::factory()->create();
    enrollStudent($s1, $class1, $year);
    enrollStudent($s2, $class2, $year);

    $guardian = Guardian::factory()->create();
    $s1->guardians()->attach($guardian->id, ['relation' => 'Mother', 'is_primary' => true, 'receive_reports' => true]);
    $s2->guardians()->attach($guardian->id, ['relation' => 'Mother', 'is_primary' => true, 'receive_reports' => true]);

    $actor = superAdmin();

    $response = $this->actingAs($actor)->get("/students/{$s1->id}");

    $response->assertInertia(fn ($page) => $page
        ->has('student.guardians')
        ->has('student.siblings')
        ->has('canManageGuardians')
    );
});

// ── R14: guardian edit page loads and update persists ────────────────────────

test('update guardian changes fields and audits the change', function () {
    $actor = managerUser();
    // created_by = actor so the unlinked-guardian visibility check passes
    $guardian = Guardian::factory()->create(['full_name' => 'Old Name', 'phone' => '0712000001', 'created_by' => $actor->id]);

    $this->actingAs($actor)->patch("/guardians/{$guardian->id}", [
        'full_name' => 'New Name',
        'phone' => '0712000002',
        'preferred_channel' => 'whatsapp',
    ])->assertRedirect();

    expect($guardian->fresh()->full_name)->toBe('New Name');
    expect($guardian->fresh()->phone_e164)->toBe('+255712000002');
    expect(AuditEvent::where('action', 'update')->where('entity_type', 'guardian')->where('entity_id', $guardian->id)->exists())->toBeTrue();
});

test('viewer cannot update a guardian', function () {
    $guardian = Guardian::factory()->create();
    $actor = viewerUser();

    $this->actingAs($actor)->patch("/guardians/{$guardian->id}", [
        'full_name' => 'Changed',
        'preferred_channel' => 'sms',
    ])->assertForbidden();
});

// ── R13g: unlinked guardian visible only to creator ───────────────────────────

test('unlinked guardian is not visible to a head who did not create it', function () {
    $guardian = Guardian::factory()->create(['created_by' => null]);

    $primarySection = Section::factory()->create(['code' => 'primary']);
    $head = User::factory()->create();
    $headRole = Role::firstOrCreate(['name' => 'head_of_primary']);
    $head->assignRole($headRole);
    guardianGrant($head, 'guardians.manage', 'guardians.view');
    $head->sections()->attach($primarySection->id);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $this->actingAs($head)
        ->patch("/guardians/{$guardian->id}", [
            'full_name' => 'Changed Name',
            'preferred_channel' => 'sms',
        ])->assertForbidden();
});

// ── R13d2: head cannot link/unlink guardian to/from out-of-section student ────

test('head_of_primary cannot link a guardian to a secondary student', function () {
    ['year' => $year] = makeGuardianClassWithYear();
    $section2 = Section::factory()->create();
    $yg2 = YearGroup::factory()->create(['section_id' => $section2->id]);
    $class2 = SchoolClass::factory()->create(['year_group_id' => $yg2->id]);
    $secondaryStudent = Student::factory()->create();
    enrollStudent($secondaryStudent, $class2, $year);

    $guardian = Guardian::factory()->create();

    $primarySection = Section::factory()->create(['code' => 'primary2']);
    $head = User::factory()->create();
    $headRole = Role::firstOrCreate(['name' => 'head_of_primary']);
    $head->assignRole($headRole);
    guardianGrant($head, 'guardians.manage', 'guardians.view', 'students.view', 'students.edit');
    $head->sections()->attach($primarySection->id);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $this->actingAs($head)
        ->post("/students/{$secondaryStudent->id}/guardians", [
            'guardian_id' => $guardian->id,
            'relation' => 'Mother',
            'is_primary' => true,
            'receive_reports' => true,
        ])->assertForbidden();
});

test('head_of_primary cannot unlink a guardian from a secondary student', function () {
    ['year' => $year] = makeGuardianClassWithYear();
    $section2 = Section::factory()->create();
    $yg2 = YearGroup::factory()->create(['section_id' => $section2->id]);
    $class2 = SchoolClass::factory()->create(['year_group_id' => $yg2->id]);
    $secondaryStudent = Student::factory()->create();
    enrollStudent($secondaryStudent, $class2, $year);

    $guardian = Guardian::factory()->create();
    $secondaryStudent->guardians()->attach($guardian->id, ['relation' => 'Mother', 'is_primary' => true, 'receive_reports' => true]);

    $primarySection = Section::factory()->create(['code' => 'primary3']);
    $head = User::factory()->create();
    $headRole = Role::firstOrCreate(['name' => 'head_of_primary']);
    $head->assignRole($headRole);
    guardianGrant($head, 'guardians.manage', 'guardians.view');
    $head->sections()->attach($primarySection->id);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $this->actingAs($head)
        ->delete("/students/{$secondaryStudent->id}/guardians/{$guardian->id}")
        ->assertForbidden();
});

// ── Explicit school-wide scope: heads with no sections see nothing ────────────

test('head with no sections cannot link a guardian', function () {
    ['year' => $year, 'class' => $class] = makeGuardianClassWithYear();
    $student = Student::factory()->create();
    enrollStudent($student, $class, $year);
    $guardian = Guardian::factory()->create();

    $head = User::factory()->create();
    $head->assignRole(Role::firstOrCreate(['name' => 'head_of_primary']));
    guardianGrant($head, 'guardians.manage', 'guardians.view', 'students.view', 'students.edit');
    // No sections assigned
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $this->actingAs($head)
        ->post("/students/{$student->id}/guardians", [
            'guardian_id' => $guardian->id,
            'relation' => 'Mother',
            'is_primary' => true,
            'receive_reports' => true,
        ])->assertForbidden();
});

test('head with no sections sees zero students via visibleTo', function () {
    ['year' => $year, 'class' => $class] = makeGuardianClassWithYear();
    $student = Student::factory()->create();
    enrollStudent($student, $class, $year);

    $head = User::factory()->create();
    $head->assignRole(Role::firstOrCreate(['name' => 'head_of_primary']));
    guardianGrant($head, 'students.view');
    // No sections assigned
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    expect(Student::visibleTo($head)->count())->toBe(0);
});

test('head with no sections cannot view a guardian linked to any student', function () {
    ['year' => $year, 'class' => $class] = makeGuardianClassWithYear();
    $student = Student::factory()->create();
    enrollStudent($student, $class, $year);
    $guardian = Guardian::factory()->create(['created_by' => null]);
    $student->guardians()->attach($guardian->id, ['relation' => 'Mother', 'is_primary' => true, 'receive_reports' => true]);

    $head = User::factory()->create();
    $head->assignRole(Role::firstOrCreate(['name' => 'head_of_primary']));
    guardianGrant($head, 'guardians.manage', 'guardians.view');
    // No sections assigned
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $this->actingAs($head)
        ->patch("/guardians/{$guardian->id}", [
            'full_name' => 'Changed',
            'preferred_channel' => 'sms',
        ])->assertForbidden();
});

// ── School-wide roles: admission_officer and accountant see everything ─────────

test('admission_officer sees all students via visibleTo', function () {
    ['year' => $year, 'class' => $class] = makeGuardianClassWithYear();
    $students = Student::factory()->count(3)->create();
    foreach ($students as $s) {
        enrollStudent($s, $class, $year);
    }

    $officer = User::factory()->create();
    $officer->assignRole(Role::firstOrCreate(['name' => 'admission_officer']));
    guardianGrant($officer, 'students.view');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    expect(Student::visibleTo($officer)->count())->toBe(3);
});

test('accountant sees all students via visibleTo', function () {
    ['year' => $year, 'class' => $class] = makeGuardianClassWithYear();
    $students = Student::factory()->count(3)->create();
    foreach ($students as $s) {
        enrollStudent($s, $class, $year);
    }

    $accountant = User::factory()->create();
    $accountant->assignRole(Role::firstOrCreate(['name' => 'accountant']));
    guardianGrant($accountant, 'students.view');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    expect(Student::visibleTo($accountant)->count())->toBe(3);
});

test('admission_officer can view any guardian', function () {
    ['year' => $year, 'class' => $class] = makeGuardianClassWithYear();
    $student = Student::factory()->create();
    enrollStudent($student, $class, $year);
    $guardian = Guardian::factory()->create(['created_by' => null]);
    $student->guardians()->attach($guardian->id, ['relation' => 'Mother', 'is_primary' => true, 'receive_reports' => true]);

    $officer = User::factory()->create();
    $officer->assignRole(Role::firstOrCreate(['name' => 'admission_officer']));
    guardianGrant($officer, 'guardians.manage', 'guardians.view');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $this->actingAs($officer)
        ->patch("/guardians/{$guardian->id}", [
            'full_name' => 'Officer Updated',
            'preferred_channel' => 'sms',
        ])->assertRedirect();
});

test('accountant can link a guardian to any student', function () {
    ['year' => $year, 'class' => $class] = makeGuardianClassWithYear();
    $student = Student::factory()->create();
    enrollStudent($student, $class, $year);
    $guardian = Guardian::factory()->create();

    $accountant = User::factory()->create();
    $accountant->assignRole(Role::firstOrCreate(['name' => 'accountant']));
    guardianGrant($accountant, 'guardians.manage', 'guardians.view', 'students.view');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $this->actingAs($accountant)
        ->post("/students/{$student->id}/guardians", [
            'guardian_id' => $guardian->id,
            'relation' => 'Father',
            'is_primary' => false,
            'receive_reports' => true,
        ])->assertRedirect();

    expect($student->guardians()->where('guardian_id', $guardian->id)->exists())->toBeTrue();
});

// ── Store with student_id auto-links and redirects ────────────────────────────

test('store with student_id creates guardian, links it, and redirects to student', function () {
    ['year' => $year, 'class' => $class] = makeGuardianClassWithYear();
    $student = Student::factory()->create();
    enrollStudent($student, $class, $year);

    $manager = managerUser();

    $this->actingAs($manager)
        ->post('/guardians', [
            'full_name' => 'Test Parent',
            'phone' => '0700000099',
            'preferred_channel' => 'sms',
            'student_id' => $student->id,
            'relation' => 'Mother',
            'is_primary' => true,
            'receive_reports' => true,
        ])->assertRedirect(route('students.show', $student));

    $guardian = Guardian::where('phone', '0700000099')->first();
    expect($guardian)->not->toBeNull();
    expect($student->guardians()->where('guardian_id', $guardian->id)->exists())->toBeTrue();
});

test('store with student_id is blocked for user who cannot link that student', function () {
    ['year' => $year, 'class' => $class] = makeGuardianClassWithYear();
    $student = Student::factory()->create();
    enrollStudent($student, $class, $year);

    $head = User::factory()->create();
    $head->assignRole(Role::firstOrCreate(['name' => 'head_of_primary']));
    guardianGrant($head, 'guardians.manage', 'guardians.view', 'students.view');
    // No sections assigned → linkStudent returns false
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $this->actingAs($head)
        ->post('/guardians', [
            'full_name' => 'Blocked Parent',
            'phone' => '0700000088',
            'preferred_channel' => 'sms',
            'student_id' => $student->id,
            'relation' => 'Father',
            'is_primary' => false,
            'receive_reports' => true,
        ])->assertForbidden();

    expect(Guardian::where('phone', '0700000088')->exists())->toBeFalse();
});

test('store raises match conflict and guardian_match is passed to student show', function () {
    ['year' => $year, 'class' => $class] = makeGuardianClassWithYear();
    $student = Student::factory()->create();
    enrollStudent($student, $class, $year);

    // Use local format so the factory sets phone_e164 correctly for matcher lookup
    $existing = Guardian::factory()->create(['phone' => '0700000077', 'phone_e164' => '+255700000077']);

    $manager = managerUser();

    $response = $this->actingAs($manager)
        ->post('/guardians', [
            'full_name' => 'Duplicate Parent',
            'phone' => '0700000077',
            'preferred_channel' => 'sms',
            'student_id' => $student->id,
            'relation' => 'Mother',
            'is_primary' => true,
            'receive_reports' => true,
        ]);

    $response->assertRedirect();
    $response->assertSessionHas('guardian_match');
    $match = $response->getSession()->get('guardian_match');
    expect($match['id'])->toBe($existing->id);
    expect($match['name'])->toBe($existing->full_name);
});
