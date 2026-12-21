<?php

namespace Tests\Feature\Attendance;

use App\Modules\Attendance\Models\SchoolClosure;
use App\Modules\Core\Models\AuditEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\AttendanceWorld;
use Tests\TestCase;

class SchoolClosureTest extends TestCase
{
    use AttendanceWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->attendanceSetUp();
    }

    public function test_an_admin_adds_and_removes_a_closure_and_both_are_audited(): void
    {
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->post('/attendance/closures', ['start_date' => '2027-03-01', 'end_date' => '2027-03-02', 'reason' => 'Public holiday'])->assertRedirect();
        $closure = SchoolClosure::firstOrFail();
        $this->assertSame($admin->id, $closure->created_by);

        $this->actingAs($admin)->delete("/attendance/closures/{$closure->id}")->assertRedirect();
        $this->assertSame(0, SchoolClosure::count());
        $this->assertSame(['school_closure.created', 'school_closure.deleted'], AuditEvent::where('action', 'like', 'school_closure.%')->orderBy('id')->pluck('action')->all());
    }

    public function test_nobody_but_admins_manage_closures_but_staff_see_them(): void
    {
        $closure = SchoolClosure::factory()->create();
        foreach (['head_of_primary', 'admission_officer', 'homeroom_teacher'] as $role) {
            $user = $this->makeUser($role, 'primary');
            $this->actingAs($user)->post('/attendance/closures', ['start_date' => '2027-03-01', 'end_date' => '2027-03-01', 'reason' => 'x'])->assertForbidden();
            $this->actingAs($user)->delete("/attendance/closures/{$closure->id}")->assertForbidden();
            $this->actingAs($user)->get('/attendance/closures')->assertOk()->assertInertia(fn ($page) => $page->where('can_manage', false));
        }
        $this->assertSame(1, SchoolClosure::count());
    }

    public function test_the_last_day_cannot_be_before_the_first(): void
    {
        $this->actingAs($this->makeUser('admin'))->post('/attendance/closures', ['start_date' => '2027-03-05', 'end_date' => '2027-03-01', 'reason' => 'x'])
            ->assertSessionHasErrors('end_date');
    }
}
