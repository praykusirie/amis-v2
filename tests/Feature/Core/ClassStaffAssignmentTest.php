<?php

namespace Tests\Feature\Core;

use App\Models\User;
use App\Modules\Core\Actions\AssignClassStaffAction;
use App\Modules\Core\Actions\RemoveClassStaffAction;
use App\Modules\Core\Models\ClassStaff;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\YearGroup;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ClassStaffAssignmentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        // Ensure roles that AssignClassStaffAction assigns exist.
        Role::firstOrCreate(['name' => 'homeroom_teacher']);
        Role::firstOrCreate(['name' => 'assistant_teacher']);
    }

    private function userWith(string ...$permissions): User
    {
        $user = User::factory()->create(['is_active' => true]);
        foreach ($permissions as $p) {
            Permission::firstOrCreate(['name' => $p]);
        }
        $user->givePermissionTo($permissions);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user;
    }

    private function staffUser(): User
    {
        $role = Role::firstOrCreate(['name' => 'subject_teacher']);
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user;
    }

    // ── Route registration ────────────────────────────────────────────────────

    public function test_class_staff_routes_are_registered(): void
    {
        $this->assertTrue(Route::has('class-staff.index'));
        $this->assertTrue(Route::has('class-staff.show'));
        $this->assertTrue(Route::has('class-staff.store'));
        $this->assertTrue(Route::has('class-staff.destroy'));
    }

    // ── Guest redirect ────────────────────────────────────────────────────────

    public function test_guest_is_redirected_on_class_staff_overview(): void
    {
        $this->get(route('class-staff.index'))->assertRedirect(route('login'));
    }

    // ── Authorization ─────────────────────────────────────────────────────────

    public function test_user_without_homeroom_manage_gets_403(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('class-staff.index'))->assertForbidden();
    }

    public function test_user_with_homeroom_manage_gets_overview_page(): void
    {
        $user = $this->userWith('homeroom.manage');
        $this->actingAs($user);

        $this->get(route('class-staff.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('teaching/class-staff/overview'));
    }

    // ── AssignClassStaffAction ────────────────────────────────────────────────

    public function test_assign_class_staff_requires_homeroom_assign_permission(): void
    {
        $actor = User::factory()->create(['is_active' => true]);
        $class = SchoolClass::factory()->create();
        $teacher = $this->staffUser();
        $action = new AssignClassStaffAction;

        $this->expectException(AuthorizationException::class);

        $action->execute($actor, $class, $teacher, 'homeroom');
    }

    public function test_assign_class_staff_refuses_inactive_teacher(): void
    {
        $actor = $this->userWith('homeroom.assign');
        $class = SchoolClass::factory()->create();
        $teacher = $this->staffUser();
        $teacher->update(['is_active' => false]);
        $action = new AssignClassStaffAction;

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('not active');

        $action->execute($actor, $class, $teacher, 'homeroom');
    }

    public function test_assign_class_staff_refuses_parent_only_account(): void
    {
        $actor = $this->userWith('homeroom.assign');
        $class = SchoolClass::factory()->create();

        $parentRole = Role::firstOrCreate(['name' => 'parent']);
        $teacher = User::factory()->create(['is_active' => true]);
        $teacher->assignRole($parentRole);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $action = new AssignClassStaffAction;

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('staff-type role');

        $action->execute($actor, $class, $teacher, 'homeroom');
    }

    public function test_assign_homeroom_refuses_second_homeroom_for_same_class(): void
    {
        $actor = $this->userWith('homeroom.assign', 'homeroom.manage', 'staff.roles.assign_limited');
        // The ladder (delegated roles) needs a rank above the teachers: an admin.
        $actor->assignRole(Role::firstOrCreate(['name' => 'admin']));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $section = Section::factory()->create();
        $actor->sections()->attach($section->id);

        $yg = YearGroup::factory()->create(['section_id' => $section->id]);
        $class = SchoolClass::factory()->create(['year_group_id' => $yg->id]);

        $teacher1 = $this->staffUser();
        $teacher2 = $this->staffUser();
        $teacher1->sections()->attach($section->id);
        $teacher2->sections()->attach($section->id);
        $action = new AssignClassStaffAction;

        // Assign first homeroom.
        $action->execute($actor, $class, $teacher1, 'homeroom');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('already has a homeroom teacher');

        $action->execute($actor, $class, $teacher2, 'homeroom');
    }

    public function test_assign_homeroom_refuses_teacher_who_is_already_homeroom_elsewhere(): void
    {
        $actor = $this->userWith('homeroom.assign', 'homeroom.manage', 'staff.roles.assign_limited');
        // The ladder (delegated roles) needs a rank above the teachers: an admin.
        $actor->assignRole(Role::firstOrCreate(['name' => 'admin']));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $section = Section::factory()->create();
        $actor->sections()->attach($section->id);

        $yg = YearGroup::factory()->create(['section_id' => $section->id]);
        $class1 = SchoolClass::factory()->create(['year_group_id' => $yg->id, 'stream' => 'A']);
        $class2 = SchoolClass::factory()->create(['year_group_id' => $yg->id, 'stream' => 'B']);

        $teacher = $this->staffUser();
        $teacher->sections()->attach($section->id);
        $action = new AssignClassStaffAction;

        // Teacher is homeroom in class1.
        $action->execute($actor, $class1, $teacher, 'homeroom');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('already a homeroom teacher');

        $action->execute($actor, $class2, $teacher, 'homeroom');
    }

    // ── DB-level unique constraint ─────────────────────────────────────────────

    public function test_db_unique_index_rejects_second_homeroom_for_same_class(): void
    {
        $class = SchoolClass::factory()->create();
        $teacher1 = User::factory()->create();
        $teacher2 = User::factory()->create();

        // Insert first homeroom directly (bypass Action).
        DB::table('class_staff')->insert([
            'class_id' => $class->id,
            'user_id' => $teacher1->id,
            'role' => 'homeroom',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Second homeroom for the same class must trigger a DB-level unique violation.
        $this->expectException(QueryException::class);

        DB::table('class_staff')->insert([
            'class_id' => $class->id,
            'user_id' => $teacher2->id,
            'role' => 'homeroom',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_db_unique_index_rejects_same_teacher_as_homeroom_in_two_classes(): void
    {
        $class1 = SchoolClass::factory()->create();
        $class2 = SchoolClass::factory()->create();
        $teacher = User::factory()->create();

        DB::table('class_staff')->insert([
            'class_id' => $class1->id,
            'user_id' => $teacher->id,
            'role' => 'homeroom',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->expectException(QueryException::class);

        DB::table('class_staff')->insert([
            'class_id' => $class2->id,
            'user_id' => $teacher->id,
            'role' => 'homeroom',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_db_unique_index_allows_multiple_assistants(): void
    {
        $class = SchoolClass::factory()->create();
        $teacher1 = User::factory()->create();
        $teacher2 = User::factory()->create();

        // Both assistants — no unique constraint violation.
        DB::table('class_staff')->insert([
            'class_id' => $class->id,
            'user_id' => $teacher1->id,
            'role' => 'assistant',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('class_staff')->insert([
            'class_id' => $class->id,
            'user_id' => $teacher2->id,
            'role' => 'assistant',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertEquals(2, ClassStaff::where('class_id', $class->id)->count());
    }

    public function test_assign_class_staff_refuses_role_outside_whitelist(): void
    {
        $actor = $this->userWith('homeroom.assign');
        $class = SchoolClass::factory()->create();
        $teacher = $this->staffUser();
        $action = new AssignClassStaffAction;

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid class staff role');

        // Bypass Form Request by calling the Action directly with an unlisted role.
        $action->execute($actor, $class, $teacher, 'admin');
    }

    // ── RemoveClassStaffAction ────────────────────────────────────────────────

    public function test_remove_class_staff_deletes_record_and_audits(): void
    {
        $actor = $this->userWith('homeroom.assign');
        $section = Section::factory()->create();
        $actor->sections()->attach($section->id);

        $yg = YearGroup::factory()->create(['section_id' => $section->id]);
        $class = SchoolClass::factory()->create(['year_group_id' => $yg->id]);
        $classStaff = ClassStaff::factory()->create(['class_id' => $class->id]);

        $action = new RemoveClassStaffAction;
        $action->execute($actor, $classStaff);

        $this->assertDatabaseMissing('class_staff', ['id' => $classStaff->id]);
        $this->assertDatabaseHas('audit_events', ['action' => 'class_staff.removed']);
    }
}
