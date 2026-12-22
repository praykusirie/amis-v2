<?php

namespace Tests\Feature\Attendance;

use App\Models\User;
use App\Modules\Attendance\Actions\SaveRegisterAction;
use App\Modules\Attendance\Models\DailyAttendance;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Identity\Models\UserPermissionRevoke;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;
use Tests\Support\AttendanceWorld;
use Tests\TestCase;

/** The access matrix for the register: who records, who corrects an earlier day, who only views, per role and class. */
class AttendanceAccessMatrixTest extends TestCase
{
    use AttendanceWorld;
    use RefreshDatabase;

    /** @var array<string, User> */
    private array $u;

    protected function setUp(): void
    {
        parent::setUp();
        $this->attendanceSetUp();
        $this->u = [
            'super_admin' => $this->makeUser('super_admin'), 'admin' => $this->makeUser('admin'),
            'head_of_primary' => $this->makeUser('head_of_primary', 'primary'),
            'head_of_secondary' => $this->makeUser('head_of_secondary', 'lower_secondary', 'igcse', 'a_level'),
            'deputy_lower' => $this->makeUser('deputy_lower_secondary', 'lower_secondary'),
            'deputy_upper' => $this->makeUser('deputy_upper_secondary', 'igcse', 'a_level'),
            'homeroom_y3' => $this->homeroomOf($this->y3), 'assistant_y3' => $this->homeroomOf($this->y3, 'assistant_teacher'),
            'homeroom_y4' => $this->homeroomOf($this->y4),
            'homeroom_y10' => $this->homeroomOf($this->y10, 'homeroom_teacher', 'igcse'),
            'subject_teacher' => $this->makeUser('subject_teacher', 'igcse'),
            'reception' => $this->makeUser('admission_officer'), 'accountant' => $this->makeUser('accountant'),
            'exam_reviewer' => $this->makeUser('exam_reviewer'), 'print_coordinator' => $this->makeUser('print_coordinator'),
            'parent' => $this->makeUser('parent'),
        ];
        $this->assignTeacher($this->u['subject_teacher'], $this->y10, $this->makeSubject());
    }

    /** @param  list<string>  $allowed */
    private function assertMatrix(string $ability, SchoolClass $class, array $allowed): void
    {
        foreach ($this->u as $name => $user) {
            $this->assertSame(in_array($name, $allowed, true), Gate::forUser($user)->allows($ability, [DailyAttendance::class, $class]), "$name may $ability {$class->display_name}");
        }
    }

    public function test_who_may_record_a_class(): void
    {
        $this->assertMatrix('record', $this->y3, ['super_admin', 'admin', 'head_of_primary', 'homeroom_y3', 'assistant_y3']);
        $this->assertMatrix('record', $this->y4, ['super_admin', 'admin', 'head_of_primary', 'homeroom_y4']);
        $this->assertMatrix('record', $this->y10, ['super_admin', 'admin', 'head_of_secondary', 'deputy_upper', 'homeroom_y10']);
        $this->assertMatrix('record', $this->y8, ['super_admin', 'admin', 'head_of_secondary', 'deputy_lower']);
    }

    public function test_reception_only_views_even_with_the_record_permission_and_every_section(): void
    {
        $this->u['reception']->givePermissionTo(Permission::findByName('attendance.daily.manage'));
        $this->u['reception']->sections()->sync(Section::pluck('id'));
        foreach ([$this->y3, $this->y8, $this->y10] as $class) {
            $this->assertFalse(Gate::forUser($this->u['reception']->fresh())->allows('record', [DailyAttendance::class, $class]));
        }
    }

    public function test_a_deputy_records_only_inside_their_band(): void
    {
        $this->assertMatrix('record', $this->y8, ['super_admin', 'admin', 'head_of_secondary', 'deputy_lower']);
        $this->assertMatrix('record', $this->y10, ['super_admin', 'admin', 'head_of_secondary', 'deputy_upper', 'homeroom_y10']);
        $this->assertMatrix('record', $this->y3, ['super_admin', 'admin', 'head_of_primary', 'homeroom_y3', 'assistant_y3']);
    }

    public function test_deputy_all_classes_widens_a_deputy_to_every_secondary_class_but_not_primary(): void
    {
        $this->u['deputy_lower']->givePermissionTo(Permission::findByName('deputy.all_classes'));
        $gate = Gate::forUser($this->u['deputy_lower']->fresh());

        $this->assertTrue($gate->allows('record', [DailyAttendance::class, $this->y10]));
        $this->assertTrue($gate->allows('record', [DailyAttendance::class, $this->y8]));
        $this->assertFalse($gate->allows('record', [DailyAttendance::class, $this->y3]));
    }

    public function test_a_deputy_without_the_record_permission_cannot_record(): void
    {
        UserPermissionRevoke::create(['user_id' => $this->u['deputy_lower']->id, 'permission_id' => Permission::findByName('attendance.daily.manage')->id]);

        $this->assertFalse(Gate::forUser($this->u['deputy_lower']->fresh())->allows('record', [DailyAttendance::class, $this->y8]));
    }

    public function test_who_may_view_a_class(): void
    {
        $this->assertMatrix('viewRegister', $this->y3, ['super_admin', 'admin', 'head_of_primary', 'homeroom_y3', 'assistant_y3', 'reception']);
        $this->assertMatrix('viewRegister', $this->y4, ['super_admin', 'admin', 'head_of_primary', 'homeroom_y4', 'reception']);
        $this->assertMatrix('viewRegister', $this->y8, ['super_admin', 'admin', 'head_of_secondary', 'deputy_lower', 'reception']);
        $this->assertMatrix('viewRegister', $this->y10, ['super_admin', 'admin', 'head_of_secondary', 'deputy_upper', 'homeroom_y10', 'reception']);
    }

    public function test_only_admins_correct_an_earlier_day(): void
    {
        $this->assertMatrix('correct', $this->y3, ['super_admin', 'admin']);
    }

    public function test_a_deputy_with_all_classes_views_every_section(): void
    {
        $this->u['deputy_lower']->givePermissionTo(Permission::findByName('deputy.all_classes'));

        $this->assertTrue(Gate::forUser($this->u['deputy_lower'])->allows('viewRegister', [DailyAttendance::class, $this->y3]));
        $this->assertFalse(Gate::forUser($this->u['deputy_lower'])->allows('record', [DailyAttendance::class, $this->y3]), 'view widens, record stays secondary');
    }

    public function test_an_inactive_account_or_a_revoked_permission_is_refused(): void
    {
        $this->u['homeroom_y3']->update(['is_active' => false]);
        $this->assertFalse(Gate::forUser($this->u['homeroom_y3']->fresh())->allows('record', [DailyAttendance::class, $this->y3]));

        UserPermissionRevoke::create(['user_id' => $this->u['assistant_y3']->id, 'permission_id' => Permission::findByName('attendance.daily.manage')->id]);
        $this->assertFalse(Gate::forUser($this->u['assistant_y3']->fresh())->allows('record', [DailyAttendance::class, $this->y3]));
    }

    public function test_the_action_checks_the_policy_itself(): void
    {
        $student = $this->enrolStudent($this->y3);

        $this->expectException(AuthorizationException::class);
        app(SaveRegisterAction::class)->execute(
            ['class_id' => $this->y3->id, 'date' => self::TODAY, 'rows' => [$this->rowFor($student)]], $this->u['deputy_lower'],
        );
    }

    public function test_the_http_routes_refuse_a_viewer(): void
    {
        $student = $this->enrolStudent($this->y3);

        $this->saveRegister($this->u['reception'], $this->y3, [$this->rowFor($student)])->assertForbidden();
        $this->saveRegister($this->u['homeroom_y4'], $this->y3, [$this->rowFor($student)])->assertForbidden();
        $this->actingAs($this->u['reception'])->get('/attendance/register?class_id='.$this->y3->id)->assertOk();
        $this->actingAs($this->u['accountant'])->get('/attendance/register')->assertForbidden();
        $this->assertSame(0, DailyAttendance::count());
    }

    public function test_the_save_and_clear_routes_are_throttled(): void
    {
        foreach (['attendance.register.store', 'attendance.register.clear'] as $name) {
            $middleware = collect(app('router')->getRoutes()->getByName($name)->gatherMiddleware());
            $this->assertTrue($middleware->contains(fn ($m) => str_starts_with((string) $m, 'throttle:')), $name);
        }
    }
}
