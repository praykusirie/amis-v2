<?php

namespace Tests\Feature\Core;

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\ClassStaff;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\StudentLeaveRequest;
use App\Modules\Core\Models\Term;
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

function pageAdmin(): User
{
    $user = User::factory()->withConfirmedTwoFactor()->create();
    $user->assignRole(Role::firstOrCreate(['name' => 'super_admin']));
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $user;
}

function pageProps($response): array
{
    return AssertableInertia::fromTestResponse($response)->toArray()['props'];
}

function pageClassIn(Section $section): SchoolClass
{
    $yg = YearGroup::factory()->create(['section_id' => $section->id]);

    return SchoolClass::factory()->create(['year_group_id' => $yg->id]);
}

// ── Leave requests: status filter ────────────────────────────────────────────

test('leave requests default to pending and can show approved, rejected or all', function () {
    $this->actingAs(pageAdmin());
    StudentLeaveRequest::factory()->create();
    StudentLeaveRequest::factory()->approved()->create();
    StudentLeaveRequest::factory()->rejected()->create();

    $statuses = fn (array $q) => collect(pageProps($this->get(route('students.leave-requests.index', $q)))['requests']['data'])->pluck('status')->sort()->values()->all();

    expect($statuses([]))->toBe(['pending']);
    expect($statuses(['status' => 'approved']))->toBe(['approved']);
    expect($statuses(['status' => 'rejected']))->toBe(['rejected']);
    expect($statuses(['status' => 'all']))->toBe(['approved', 'pending', 'rejected']);
});

test('leave requests ignore an unknown status and echo the effective one', function () {
    $this->actingAs(pageAdmin());
    StudentLeaveRequest::factory()->create();
    StudentLeaveRequest::factory()->approved()->create();

    $props = pageProps($this->get(route('students.leave-requests.index', ['status' => "x' or '1'='1"])));

    expect(collect($props['requests']['data'])->pluck('status')->all())->toBe(['pending']);
    expect($props['filters'])->toBe(['status' => 'pending']);
});

test('leave requests list does not run extra queries per row', function () {
    $this->actingAs(pageAdmin());
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('students.leave-requests.index', ['status' => 'all']))->assertOk();

        return count(DB::getQueryLog());
    };

    $class = pageClassIn(Section::factory()->create());
    StudentLeaveRequest::factory()->count(2)->approved()->create(['class_id' => $class->id]);
    $count();
    $few = $count();
    StudentLeaveRequest::factory()->count(10)->rejected()->create(['class_id' => $class->id]);

    expect($count())->toBe($few);
});

test('leave requests index still needs students.leave.approve', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('students.leave-requests.index'))->assertForbidden();
});

// Characterisation test for the scope question raised in review (reported, deliberately not changed in UI-1b):
// index and approve/reject are permission-only, with no section or class scoping.
test('FINDING: leave requests index is not scoped to the viewer sections', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $mine = pageClassIn(Section::factory()->create());
    $other = pageClassIn(Section::factory()->create());
    StudentLeaveRequest::factory()->create(['class_id' => $mine->id]);
    $foreign = StudentLeaveRequest::factory()->create(['class_id' => $other->id]);

    $viewer = User::factory()->create();
    Permission::firstOrCreate(['name' => 'students.leave.approve']);
    $viewer->givePermissionTo('students.leave.approve');
    ClassStaff::factory()->homeroom()->create(['user_id' => $viewer->id, 'class_id' => $mine->id]);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $ids = collect(pageProps($this->actingAs($viewer)->get(route('students.leave-requests.index')))['requests']['data'])->pluck('id');

    expect($ids)->toContain($foreign->id); // today: sees another section's request
});

// ── Academic years ───────────────────────────────────────────────────────────

test('academic years index tells the page whether the viewer can add or set current', function () {
    $viewer = User::factory()->create();
    Permission::firstOrCreate(['name' => 'academic_years.view']);
    $viewer->givePermissionTo('academic_years.view');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    expect(pageProps($this->actingAs($viewer)->get(route('academic-years.index')))['canManage'])->toBeFalse();
    expect(pageProps($this->actingAs(pageAdmin())->get(route('academic-years.index')))['canManage'])->toBeTrue();
});

test('setting the current year from the list goes back with a success message', function () {
    $this->actingAs(pageAdmin());
    $current = AcademicYear::factory()->create(['is_current' => true, 'start_date' => '2025-09-01', 'end_date' => '2026-07-31']);
    $new = AcademicYear::factory()->create(['is_current' => false, 'start_date' => '2026-09-01', 'end_date' => '2027-07-31']);
    // Reuse the production seeding path for terms and level terms.
    $term = Term::factory()->create(['academic_year_id' => $new->id, 'sort_order' => 1]);
    foreach (['primary', 'secondary'] as $level) {
        LevelTerm::factory()->create(['term_id' => $term->id, 'level' => $level]);
    }

    $this->from(route('academic-years.index'))
        ->post(route('academic-years.set-current', $new))
        ->assertRedirect(route('academic-years.index'))
        ->assertSessionHas('message', "{$new->year_label} is now the current academic year.");

    expect($current->fresh()->is_current)->toBeFalse();
});

// ── Sections: flashes ────────────────────────────────────────────────────────

test('deleting a section tells the user it worked', function () {
    $this->actingAs(pageAdmin());
    $section = Section::factory()->create(['name' => 'Spare']);

    $this->delete(route('sections.destroy', $section))
        ->assertRedirect(route('sections.index'))
        ->assertSessionHas('message', "Section 'Spare' deleted.");
});

// ── Section filter on class lists ────────────────────────────────────────────

test('class lists filter by section and offer only the sections the viewer may use', function (string $route) {
    $this->actingAs(pageAdmin());
    $a = Section::factory()->create();
    $b = Section::factory()->create();
    $classA = pageClassIn($a);
    pageClassIn($b);

    $props = pageProps($this->get(route($route, ['section_id' => $a->id])));
    $key = $route === 'year-groups.index' ? 'yearGroups' : 'classes';
    $sectionIds = collect($props[$key])->map(fn ($r) => $r['year_group']['section_id'] ?? $r['section_id'])->unique()->values()->all();

    expect($sectionIds)->toBe([$a->id]);
    expect($props['filters'])->toBe(['section_id' => $a->id]);
    expect(collect($props['sections'])->pluck('id')->all())->toContain($a->id, $b->id);
    expect($classA->exists)->toBeTrue();
})->with(['classes.index', 'year-groups.index', 'class-staff.index', 'student-subjects.index', 'teacher-assignments.index']);

test('a section deputy cannot widen the class list with another section id', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $mine = Section::factory()->create();
    $other = Section::factory()->create();
    pageClassIn($mine);
    pageClassIn($other);
    $deputy = User::factory()->create();
    $deputy->assignRole('head_of_primary');
    $deputy->sections()->attach($mine->id);

    $props = pageProps($this->actingAs($deputy)->get(route('classes.index', ['section_id' => $other->id])));

    expect($props['classes'])->toBe([]);
    expect(collect($props['sections'])->pluck('id')->all())->toBe([$mine->id]);
});

test('class staff overview counts staff without loading the staff members', function () {
    $this->actingAs(pageAdmin());
    $class = pageClassIn(Section::factory()->create());
    ClassStaff::factory()->homeroom()->create(['class_id' => $class->id]);
    ClassStaff::factory()->assistant()->create(['class_id' => $class->id]);

    $row = pageProps($this->get(route('class-staff.index')))['classes'][0];

    expect($row['class_staff_count'])->toBe(2);
    expect($row)->not->toHaveKey('class_staff');
});
