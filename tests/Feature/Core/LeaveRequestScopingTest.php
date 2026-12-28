<?php

use App\Models\User;
use App\Modules\Core\Models\ClassStaff;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\StudentLeaveRequest;
use App\Modules\Core\Models\YearGroup;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SectionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, SectionSeeder::class]);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

function lrSection(string $code): Section
{
    return Section::where('code', $code)->firstOrFail();
}

function lrClass(string $code): SchoolClass
{
    return SchoolClass::factory()->create([
        'year_group_id' => YearGroup::factory()->create(['section_id' => lrSection($code)->id])->id,
    ]);
}

/** A request for a student enrolled in a class of section $code. */
function lrRequest(string $code, array $attrs = [], ?SchoolClass $class = null): StudentLeaveRequest
{
    $class ??= lrClass($code);
    $student = Student::factory()->create();
    Enrollment::factory()->create(['student_id' => $student->id, 'class_id' => $class->id]);

    return StudentLeaveRequest::factory()->create(['student_id' => $student->id, 'class_id' => $class->id, ...$attrs]);
}

function lrUser(string $role, array $sections = []): User
{
    $user = User::factory()->withConfirmedTwoFactor()->create();
    $user->assignRole($role);
    foreach ($sections as $code) {
        $user->sections()->attach(lrSection($code)->id);
    }
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $user;
}

function lrIds($response): array
{
    return collect(AssertableInertia::fromTestResponse($response)->toArray()['props']['requests']['data'])->pluck('id')->sort()->values()->all();
}

function lrIndex(User $user, array $q = []): array
{
    return lrIds(test()->actingAs($user)->get(route('students.leave-requests.index', $q)));
}

function lrAssertUntouched(StudentLeaveRequest $r): void
{
    expect($r->fresh()->status)->toBe('pending')
        ->and($r->student->fresh()->status)->not->toBe('left');
}

test('a per-user grant scoped to one section sees only that section and cannot act on another', function () {
    $mine = lrRequest('primary');
    $foreign = lrRequest('igcse');
    $viewer = User::factory()->create();
    Permission::firstOrCreate(['name' => 'students.leave.approve']);
    $viewer->givePermissionTo('students.leave.approve');
    $viewer->sections()->attach(lrSection('primary')->id);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    expect(lrIndex($viewer))->toBe([$mine->id]);
    $this->actingAs($viewer)->post(route('leave-requests.approve', $foreign), ['review_note' => 'x'])->assertForbidden();
    $this->actingAs($viewer)->post(route('leave-requests.reject', $foreign), ['review_note' => 'x'])->assertForbidden();
    lrAssertUntouched($foreign);
});

test('admin and super_admin see and approve everything', function (string $role) {
    $a = lrRequest('primary');
    $b = lrRequest('igcse');
    $admin = lrUser($role);

    expect(lrIndex($admin))->toBe(collect([$a->id, $b->id])->sort()->values()->all());
    $this->actingAs($admin)->post(route('leave-requests.approve', $b), ['review_note' => 'ok'])->assertRedirect();
    expect($b->fresh()->status)->toBe('approved');
})->with(['admin', 'super_admin']);

test('each head and deputy sees and acts only in their own sections', function (string $role, array $own, array $others) {
    $mine = collect($own)->map(fn ($c) => lrRequest($c));
    $foreign = collect($others)->map(fn ($c) => lrRequest($c));
    $user = lrUser($role, $own);

    expect(lrIndex($user))->toBe($mine->pluck('id')->sort()->values()->all());

    foreach ($foreign as $r) {
        $this->actingAs($user)->post(route('leave-requests.approve', $r), ['review_note' => 'x'])->assertForbidden();
        $this->actingAs($user)->post(route('leave-requests.reject', $r), ['review_note' => 'x'])->assertForbidden();
        lrAssertUntouched($r);
    }
    $this->actingAs($user)->post(route('leave-requests.approve', $mine[0]), ['review_note' => 'ok'])->assertRedirect();
    expect($mine[0]->fresh()->status)->toBe('approved')->and($mine[0]->student->fresh()->status)->toBe('left');
})->with([
    'head_of_primary' => ['head_of_primary', ['primary', 'early_years'], ['lower_secondary', 'igcse', 'a_level']],
    'head_of_secondary' => ['head_of_secondary', ['lower_secondary', 'igcse', 'a_level'], ['primary', 'early_years']],
    'deputy_lower_secondary' => ['deputy_lower_secondary', ['lower_secondary', 'igcse', 'a_level'], ['primary', 'early_years']],
    'deputy_upper_secondary' => ['deputy_upper_secondary', ['lower_secondary', 'igcse', 'a_level'], ['primary', 'early_years']],
]);

test('a head still sees their section\'s decided requests but not another section\'s', function () {
    $mineApproved = lrRequest('primary', ['status' => 'approved']);
    $mineRejected = lrRequest('primary', ['status' => 'rejected']);
    lrRequest('igcse', ['status' => 'approved']);
    $head = lrUser('head_of_primary', ['primary']);

    expect(lrIndex($head, ['status' => 'approved']))->toBe([$mineApproved->id]);
    expect(lrIndex($head, ['status' => 'all']))->toBe(collect([$mineApproved->id, $mineRejected->id])->sort()->values()->all());
});

test('homeroom teacher can request but not list, approve or reject', function () {
    $r = lrRequest('primary');
    $teacher = lrUser('homeroom_teacher');
    ClassStaff::factory()->homeroom()->create(['user_id' => $teacher->id, 'class_id' => $r->class_id]);

    $this->actingAs($teacher)->post(route('students.leave-requests.store', $r->student), ['leave_date' => now()->addDays(3)->toDateString(), 'reason' => 'Family event'])->assertRedirect();
    $this->actingAs($teacher)->get(route('students.leave-requests.index'))->assertForbidden();
    $this->actingAs($teacher)->post(route('leave-requests.approve', $r), ['review_note' => 'x'])->assertForbidden();
    $this->actingAs($teacher)->post(route('leave-requests.reject', $r), ['review_note' => 'x'])->assertForbidden();
});

test('a user without the permission is refused everywhere', function () {
    $r = lrRequest('primary');
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('students.leave-requests.index'))->assertForbidden();
    $this->actingAs($user)->post(route('leave-requests.approve', $r), ['review_note' => 'x'])->assertForbidden();
    $this->actingAs($user)->post(route('leave-requests.reject', $r), ['review_note' => 'x'])->assertForbidden();
});

test('the current section decides visibility after the student moves', function () {
    $r = lrRequest('primary');
    $head = lrUser('head_of_primary', ['primary']);
    expect(lrIndex($head))->toBe([$r->id]);

    $r->student->activeEnrollment->update(['class_id' => lrClass('igcse')->id]);

    expect(lrIndex($head))->toBe([]);
    $this->actingAs($head)->post(route('leave-requests.approve', $r), ['review_note' => 'x'])->assertForbidden();
    lrAssertUntouched($r);
});

test('a student who has already left is out of a head\'s reach; an admin gets the action error', function () {
    $r = lrRequest('primary');
    $r->student->activeEnrollment->update(['status' => 'left']);
    $r->student->update(['status' => 'left']);

    $this->actingAs(lrUser('head_of_primary', ['primary']))->post(route('leave-requests.approve', $r), ['review_note' => 'x'])->assertForbidden();
    $this->actingAs(lrUser('admin'))->post(route('leave-requests.approve', $r), ['review_note' => 'x'])->assertSessionHasErrors('leave');
});

test('a head with no sections sees nothing', function () {
    lrRequest('primary');

    expect(lrIndex(lrUser('head_of_primary')))->toBe([]);
});

test('a head who is also a homeroom teacher is scoped to their class only', function () {
    $own = lrRequest('primary');
    lrRequest('primary');
    $head = lrUser('head_of_primary', ['primary']);
    ClassStaff::factory()->homeroom()->create(['user_id' => $head->id, 'class_id' => $own->class_id]);

    expect(lrIndex($head))->toBe([$own->id]);
});

test('only an admin may review their own request', function () {
    $head = lrUser('head_of_primary', ['primary']);
    $own = lrRequest('primary', ['requested_by' => $head->id]);

    $this->actingAs($head)->post(route('leave-requests.approve', $own), ['review_note' => 'x'])->assertForbidden();
    $this->actingAs($head)->post(route('leave-requests.reject', $own), ['review_note' => 'x'])->assertForbidden();
    lrAssertUntouched($own);

    $admin = lrUser('admin');
    $adminOwn = lrRequest('primary', ['requested_by' => $admin->id]);
    $this->actingAs($admin)->post(route('leave-requests.approve', $adminOwn), ['review_note' => 'ok'])->assertRedirect();
    expect($adminOwn->fresh()->status)->toBe('approved');
});

test('index query count does not grow with the number of requests', function () {
    $head = lrUser('head_of_primary', ['primary']);
    $class = lrClass('primary');
    $count = function () use ($head) {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($head)->get(route('students.leave-requests.index'))->assertOk();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };

    foreach (range(1, 5) as $_) {
        lrRequest('primary', [], $class);
    }
    $count(); // warm the permission cache so cold-start queries do not skew the comparison
    $few = $count();
    foreach (range(1, 25) as $_) {
        lrRequest('primary', [], $class);
    }

    expect($count())->toBe($few);
});

test('admission officer and accountant cannot review even with a per-user grant', function (string $role) {
    $r = lrRequest('primary');
    $user = lrUser($role);
    $user->givePermissionTo('students.leave.approve');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $this->actingAs($user)->post(route('leave-requests.approve', $r), ['review_note' => 'x'])->assertForbidden();
    $this->actingAs($user)->post(route('leave-requests.reject', $r), ['review_note' => 'x'])->assertForbidden();
    expect(lrIndex($user))->toBe([]);
    lrAssertUntouched($r);
})->with(['admission_officer', 'accountant']);

test('approve and reject flash the withdrawal wording', function () {
    $admin = lrUser('admin');
    $approve = lrRequest('primary', ['status' => 'pending']);
    $reject = lrRequest('primary', ['status' => 'pending']);

    $this->actingAs($admin)->post(route('leave-requests.approve', $approve), ['review_note' => 'ok'])
        ->assertSessionHas('message', 'Withdrawal request approved.');
    $this->actingAs($admin)->post(route('leave-requests.reject', $reject), ['review_note' => 'no'])
        ->assertSessionHas('message', 'Withdrawal request rejected.');
});

test('submit flashes the withdrawal wording', function () {
    $admin = lrUser('admin');
    $class = lrClass('primary');
    $student = Student::factory()->create();
    Enrollment::factory()->create(['student_id' => $student->id, 'class_id' => $class->id, 'status' => 'active']);

    $this->actingAs($admin)->post(route('students.leave-requests.store', $student), [
        'leave_date' => now()->addDays(7)->format('Y-m-d'),
        'reason' => 'Family is moving abroad.',
    ])->assertSessionHas('message', 'Withdrawal request submitted.');
});

test('the list reports how many requests are pending, approved and rejected inside the viewer\'s scope only', function () {
    lrRequest('primary', ['status' => 'pending']);
    lrRequest('primary', ['status' => 'pending']);
    lrRequest('primary', ['status' => 'approved']);
    lrRequest('igcse', ['status' => 'rejected']);
    lrRequest('igcse', ['status' => 'pending']);
    $head = lrUser('head_of_primary', ['primary']);
    $admin = lrUser('admin');

    $counts = fn (User $user) => AssertableInertia::fromTestResponse(test()->actingAs($user)->get(route('students.leave-requests.index')))->toArray()['props']['counts'];

    expect($counts($head))->toBe(['pending' => 2, 'approved' => 1, 'rejected' => 0, 'all' => 3])
        ->and($counts($admin))->toBe(['pending' => 3, 'approved' => 1, 'rejected' => 1, 'all' => 5]);
});
