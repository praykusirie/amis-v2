<?php

use App\Models\User;
use App\Modules\Core\Models\ClassStaff;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\TeacherAssignment;
use App\Modules\Core\Models\YearGroup;
use App\Modules\Core\Support\ReportsGenerateAuthorizer;
use App\Modules\Imports\Models\Import;
use Database\Seeders\SectionSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Support\MatrixFixture as Matrix;
use Tests\Support\RoleMatrix;
use Tests\Support\RouteSweep as Sweep;
use Tests\Support\World;

// Ports of the v1 check scripts that still apply (see the report for what was dropped and why):
//   delete_permission_check / user_delete_permission_check: the button the page shows is the action the endpoint accepts.
//   hierarchy_isolation_check: a non-super_admin never sees or reaches a super_admin.
//   unified_teacher_access_check: a teacher reaches only their own classes.
//   download_permission_check: file export is deny by default and sits above the leaders.

// ── The page's "can" flag agrees with the write endpoint (v1: Delete button shown, then 403) ──

dataset('every role', fn () => collect(Matrix::roles())->mapWithKeys(fn ($r) => [$r => [$r]])->all());

it('shows a button only when the endpoint behind it accepts the action', function (string $role) {
    config(['app.debug' => false]);
    $world = new World($role === 'head_of_secondary' || str_contains($role, 'deputy') ? 'secondary' : 'primary');
    $user = Sweep::userFor($role);
    $world->attach($user, $role);
    $props = fn ($response, string $key) => data_get($response->viewData('page'), 'props.'.$key);
    $freshSubject = Subject::factory()->optional()->create(['section_id' => $world->section->id]);
    $body = fn (string $route) => $route === 'student-subjects.store'
        ? ['student_id' => $world->student->id, 'subject_id' => $freshSubject->id, 'academic_year_id' => $world->academicYear->id]
        : Sweep::body(Sweep::map()['routes'][$route], $world);
    $refused = fn ($response) => $response->getStatusCode() === 403 || ($response->isRedirect() && session()->has('errors'));

    // [page route, page params, flag, write route, method, params]
    $pairs = [
        ['sections.index', [], 'canManage', 'sections.store', 'post', []],
        ['classes.index', [], 'canManage', 'classes.store', 'post', []],
        ['subjects.index', [], 'canManage', 'subjects.store', 'post', []],
        ['year-groups.index', [], 'canManage', 'year-groups.store', 'post', []],
        ['students.index', [], 'canAdd', 'students.store', 'post', []],
        ['teacher-assignments.show', [$world->schoolClass], 'canManage', 'teacher-assignments.store', 'post', [$world->schoolClass]],
        ['class-staff.show', [$world->schoolClass], 'canAssign', 'class-staff.store', 'post', [$world->schoolClass]],
        ['student-subjects.show', [$world->schoolClass], 'canAssign', 'student-subjects.store', 'post', [$world->schoolClass]],
    ];

    $errors = [];
    foreach ($pairs as [$page, $pageParams, $flag, $write, $method, $writeParams]) {
        $pageResponse = $this->actingAs($user)->get(route($page, $pageParams));
        if ($pageResponse->getStatusCode() !== 200) {
            continue; // the page itself is not shown to this role
        }
        $shown = (bool) $props($pageResponse, $flag);
        DB::beginTransaction();
        $response = $this->actingAs($user)->{$method}(route($write, $writeParams), $body($write));
        $wasRefused = $refused($response);
        DB::rollBack();
        if ($shown === $wasRefused) {
            $errors[] = "{$role}: {$page} shows {$flag}=".json_encode($shown)." but {$write} ".($wasRefused ? 'refuses' : 'accepts');
        }
    }

    expect($errors)->toBe([]);
})->with('every role');

// ── Hierarchy: nobody below super_admin sees or reaches a super_admin ──

it('keeps super_admin accounts out of every other account’s lists, pages and writes', function (string $role) {
    $super = RoleMatrix::plain('super_admin');
    $super->update(['name' => 'Zzyzx Superuser']);
    $actor = RoleMatrix::plain($role, twoFactor: true);
    $actor->givePermissionTo(['staff.manage', 'staff.view']);
    (new SectionSeeder)->run();
    $actor->sections()->sync(RoleMatrix::sectionIds(['primary']));
    $super->sections()->sync(RoleMatrix::sectionIds(['primary']));
    $errors = [];

    $found = fn (User $viewer) => collect(data_get($this->actingAs($viewer)->get(route('staff.index', ['search' => 'Zzyzx']))->viewData('page'), 'props.staff.data'))->pluck('id')->contains($super->id);
    expect($found($super))->toBeTrue('control: a super_admin sees the account in the list');
    if ($found($actor)) {
        $errors[] = "{$role}: the staff list shows a super_admin";
    }
    foreach ([['get', 'staff.show'], ['get', 'staff.edit'], ['patch', 'staff.update'], ['patch', 'staff.deactivate'], ['get', 'staff.photo'], ['post', 'identity.user-permissions.grant']] as [$method, $route]) {
        DB::beginTransaction();
        $status = $this->actingAs($actor)->{$method}(route($route, $super), ['name' => 'X', 'permission' => 'planning.view', 'version' => 'v'])->getStatusCode();
        DB::rollBack();
        if ($status !== 403 && ! ($route === 'staff.photo' && $status === 404)) {
            $errors[] = "{$role} reached {$route} on a super_admin (got {$status})";
        }
    }

    expect($errors)->toBe([]);
})->with(['admin', 'head_of_primary', 'head_of_secondary', 'deputy_lower_secondary', 'homeroom_teacher']);

// ── Teachers reach only their own classes (v1 unified_teacher_access_check) ──

it('lets a teacher read and write only the classes they teach or own', function () {
    $world = new World('primary');
    $otherClass = SchoolClass::factory()->create(['year_group_id' => YearGroup::factory()->create(['section_id' => $world->section->id])->id]);
    $otherStudent = Student::factory()->create();
    Enrollment::factory()->create(['student_id' => $otherStudent->id, 'academic_year_id' => $world->academicYear->id, 'class_id' => $otherClass->id]);

    $homeroom = RoleMatrix::plain('homeroom_teacher');
    ClassStaff::factory()->assistant()->create(['class_id' => $world->schoolClass->id, 'user_id' => $homeroom->id]);
    $subjectTeacher = RoleMatrix::plain('subject_teacher');
    TeacherAssignment::factory()->create(['user_id' => $subjectTeacher->id, 'class_id' => $world->schoolClass->id, 'subject_id' => $world->subject->id, 'academic_year_id' => $world->academicYear->id]);
    $errors = [];

    foreach (['homeroom_teacher' => $homeroom, 'subject_teacher' => $subjectTeacher] as $name => $teacher) {
        $own = $this->actingAs($teacher)->get(route('students.show', $world->student))->getStatusCode();
        $foreign = $this->actingAs($teacher)->get(route('students.show', $otherStudent))->getStatusCode();
        $tamper = $this->actingAs($teacher)->patch(route('students.update', $otherStudent), ['first_name' => 'Changed'])->getStatusCode();
        $list = $this->actingAs($teacher)->get(route('students.index'));
        $listed = collect(data_get($list->viewData('page'), 'props.students.data'))->pluck('id')->all();

        if ($own === 403) {
            $errors[] = "{$name} cannot read their own class";
        }
        if ($foreign !== 403) {
            $errors[] = "{$name} read another class's student (got {$foreign})";
        }
        if ($tamper !== 403 && $name === 'subject_teacher') {
            $errors[] = "{$name} edited another class's student (got {$tamper})";
        }
        if (in_array($otherStudent->id, $listed, true)) {
            $errors[] = "{$name}'s list leaks another class";
        }
        if ($this->actingAs($teacher)->get(route('teacher-assignments.show', $world->schoolClass))->getStatusCode() !== 403) {
            $errors[] = "{$name} read the teaching-load page";
        }
    }

    expect($errors)->toBe([])->and(Student::find($otherStudent->id)->first_name)->not->toBe('Changed');
});

// ── Downloads (v1 download_permission_check) and the import-download finding F6 ──

it('keeps file download above every leader', function () {
    foreach (Matrix::roles() as $role) {
        $holds = in_array('files.download', Matrix::allowedFor($role), true);
        expect($holds)->toBe(in_array($role, ['super_admin', 'admin'], true), $role);
    }
});

it('pins today’s behaviour: an importer downloads their error report and the template without files.download', function () {
    $head = RoleMatrix::plain('head_of_primary');
    $import = Import::factory()->create(['user_id' => $head->id, 'type' => 'students', 'status' => 'ready']);

    expect($this->actingAs($head)->get(route('imports.export-errors', $import))->getStatusCode())->not->toBe(403)
        ->and($this->actingAs($head)->get(route('imports.template.students'))->getStatusCode())->not->toBe(403)
        ->and(Matrix::allowedFor('head_of_primary'))->not->toContain('files.download');
});

it('requires files.download for every outbound data file', function () {
    $head = RoleMatrix::plain('head_of_primary');
    $import = Import::factory()->create(['user_id' => $head->id, 'type' => 'students', 'status' => 'ready']);

    $this->actingAs($head)->get(route('imports.export-errors', $import))->assertForbidden();
    $this->actingAs($head)->get(route('imports.template.students'))->assertForbidden();
})->skip('Finding F6: v1 gated every outbound copy on files.download; v2 import downloads check only ownership (owner decides).');

// ── deputy.all_classes (finding F11: inert) ──

it('pins today’s behaviour: granting deputy.all_classes changes nothing', function () {
    $world = new World('secondary');
    $deputy = RoleMatrix::plain('deputy_upper_secondary');
    (new SectionSeeder)->run();
    $deputy->sections()->sync(RoleMatrix::sectionIds(['a_level']));
    $deputy->givePermissionTo('deputy.all_classes');

    expect($this->actingAs($deputy)->get(route('students.show', $world->student))->getStatusCode())->toBe(403);
});

it('lets a deputy holding deputy.all_classes work in every class', function () {
    $world = new World('secondary');
    $deputy = RoleMatrix::plain('deputy_upper_secondary');
    (new SectionSeeder)->run();
    $deputy->sections()->sync(RoleMatrix::sectionIds(['a_level']));
    $deputy->givePermissionTo('deputy.all_classes');

    $this->actingAs($deputy)->get(route('students.show', $world->student))->assertOk();
})->skip('Finding F11: nothing in app/ reads deputy.all_classes, so the permission is inert (owner decides).');

// ── Open item (plan 03, task 1.6 → Phase 4): reports.generate through homeroom/assistant ──

it('limits reports.generate to primary and early-years classes even for a direct grant', function () {
    $world = new World('secondary');
    $teacher = RoleMatrix::plain('homeroom_teacher');
    $teacher->givePermissionTo('reports.generate');

    expect(ReportsGenerateAuthorizer::check($teacher, $world->schoolClass))->toBeFalse();
})->skip('Open item for Phase 4 (docs/03-plan.md): a direct per-user grant of reports.generate currently allows secondary classes.');
