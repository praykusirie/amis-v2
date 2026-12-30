<?php

namespace Tests\Feature\Dashboard;

use App\Models\User;
use App\Modules\Assessment\Support\MarkRoster;
use App\Modules\Attendance\Support\AttendanceAccess;
use App\Modules\Attendance\Support\AttendanceAlerts;
use App\Modules\Attendance\Support\DashboardPage;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\StudentLeaveRequest;
use App\Modules\Core\Support\LeadersDashboard;
use App\Modules\Identity\Models\UserPermissionRevoke;
use App\Modules\Reporting\Models\ReportCard;
use App\Modules\Reporting\Models\ReportTemplate;
use App\Modules\Reporting\Support\ClassCardsStatus;
use Carbon\CarbonImmutable;
use Database\Seeders\ReportingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;
use Tests\Support\AttendanceWorld;
use Tests\TestCase;

/** The leaders' dashboard shows, for each person, the numbers of the pages it links to, on a fake school. */
class LeadersDashboardTest extends TestCase
{
    use AttendanceWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->attendanceSetUp();
        $this->seed(ReportingSeeder::class);
        $this->primaryTerm();
    }

    /** @return array<string, mixed> */
    private function dash(User $user): array
    {
        $this->actingAs($user);

        return app(LeadersDashboard::class)->for($user);
    }

    private function leader(string $role, string ...$sections): User
    {
        return $this->makeUser($role, ...$sections);
    }

    /** @param  list<array<string, mixed>>  $rows */
    private function record(SchoolClass $class, array $rows): void
    {
        $this->saveRegister($this->makeUser('admin'), $class, $rows)->assertOk();
    }

    private function card(Student $student, string $state, int $version = 1): ReportCard
    {
        return ReportCard::factory()->{$state}()->create([
            'template_id' => ReportTemplate::where('key', 'primary_y3_6')->value('id'),
            'student_id' => $student->id,
            'level_term_id' => $this->primaryTerm()->id,
            'version' => $version,
        ]);
    }

    // ── Each card equals the page it links to ─────────────────────────────────

    public function test_present_today_equals_the_attendance_dashboard_for_the_same_person(): void
    {
        $a = $this->enrolStudent($this->y4);
        $b = $this->enrolStudent($this->y4);
        $this->enrolStudent($this->y4);
        $this->record($this->y4, [$this->rowFor($a), $this->rowFor($b, 'absent')]);
        $head = $this->leader('head_of_primary', 'primary');

        $page = app(DashboardPage::class)->snapshot($head, 'day', self::TODAY)['totals'];
        $present = $this->dash($head)['cards']['present'];

        $this->assertSame($page['pct_present'], $present['pct']);
        $this->assertSame((int) $page['present'], $present['present']);
        $this->assertSame((int) $page['students'], $present['students']);
        $this->assertSame((int) $page['not_recorded'], $present['not_recorded']);
        $this->assertSame(33, $present['pct']);
    }

    public function test_unrecorded_classes_equal_the_attendance_alerts_total(): void
    {
        $this->enrolStudent($this->y3);
        $this->enrolStudent($this->y4);
        $head = $this->leader('head_of_primary', 'primary');

        $alerts = app(AttendanceAlerts::class)->unrecorded((new AttendanceAccess($head))->classes())['total'];

        $this->assertGreaterThan(0, $alerts);
        $this->assertSame($alerts, $this->dash($head)['cards']['unrecorded']);
    }

    public function test_students_by_section_equal_the_students_list_counts(): void
    {
        $this->enrolStudent($this->y3);
        $this->enrolStudent($this->y4);
        $this->enrolStudent($this->y8);
        $this->enrolStudent($this->y10);
        $this->enrolStudent($this->y10, 'left');
        $admin = $this->makeUser('admin');

        foreach ($this->dash($admin)['sections'] as $row) {
            $id = Section::where('code', $row['code'])->value('id');
            $this->actingAs($admin)->get('/students?section_id='.$id)->assertInertia(
                fn (AssertableInertia $p) => $p->where('counts.active', $row['students']),
            );
        }
        $this->assertSame(2, collect($this->dash($admin)['sections'])->firstWhere('code', 'primary')['students']);
        $this->assertSame(1, collect($this->dash($admin)['sections'])->firstWhere('code', 'igcse')['students']);
    }

    public function test_withdrawal_requests_equal_the_requests_list_pending_count(): void
    {
        $student = $this->enrolStudent($this->y4);
        $other = $this->enrolStudent($this->y10);
        StudentLeaveRequest::factory()->create(['student_id' => $student->id, 'class_id' => $this->y4->id]);
        StudentLeaveRequest::factory()->create(['student_id' => $other->id, 'class_id' => $this->y10->id]);
        StudentLeaveRequest::factory()->approved()->create(['student_id' => $student->id, 'class_id' => $this->y4->id]);
        $head = $this->leader('head_of_primary', 'primary');

        $this->actingAs($head)->get('/students/leave-requests')->assertInertia(fn (AssertableInertia $p) => $p->where('counts.pending', 1));

        $this->assertSame(1, $this->dash($head)['cards']['withdrawals']);
        $this->assertSame(2, $this->dash($this->makeUser('admin'))['cards']['withdrawals']);
    }

    public function test_report_cards_waiting_equal_the_class_pages_and_the_approval_policy(): void
    {
        $ready = $this->enrolStudent($this->y4);
        $approved = $this->enrolStudent($this->y4);
        $none = $this->enrolStudent($this->y4);
        $again = $this->enrolStudent($this->y3);
        $this->card($ready, 'draft');
        $this->card($approved, 'approved');
        $this->card($again, 'approved', 1);
        $this->card($again, 'draft', 2);
        $head = $this->leader('head_of_primary', 'primary');
        $term = $this->primaryTerm();

        $expected = 0;
        foreach ([$this->y3, $this->y4] as $class) {
            $this->assertTrue($head->can('approveClass', [ReportCard::class, $class, $term]));
            $ids = MarkRoster::classStudentIds($class, $this->year->id);
            $status = app(ClassCardsStatus::class)->for($class, $term, $ids);
            $expected += $status['counts']['ready'] - $status['approval']['approved'] - $status['approval']['published'];
        }

        $this->assertSame(2, $expected);
        $this->assertSame($expected, $this->dash($head)['cards']['cards_waiting']);
        $this->assertNotNull($none);

        // A waiting card in another section is not this head's, but the admin's.
        $secondary = $this->enrolStudent($this->y10);
        ReportCard::factory()->draft()->create(['template_id' => ReportTemplate::where('key', 'secondary')->value('id'), 'student_id' => $secondary->id, 'level_term_id' => $this->term->id]);
        $this->assertSame(2, $this->dash($head)['cards']['cards_waiting']);
        $this->assertSame(3, $this->dash($this->makeUser('admin'))['cards']['cards_waiting']);
    }

    public function test_the_five_day_strip_equals_the_attendance_dashboard_week(): void
    {
        $a = $this->enrolStudent($this->y4);
        $this->enrolStudent($this->y4);
        $this->record($this->y4, [$this->rowFor($a)]);
        $head = $this->leader('head_of_primary', 'primary');

        $rows = app(DashboardPage::class)->snapshot($head, 'week', self::TODAY)['rows'];
        $week = $this->dash($head)['week'];

        $this->assertSame(array_column($rows, 'date'), array_column($week, 'date'));
        $this->assertSame(array_column($rows, 'pct_present'), array_column($week, 'pct'));
        $this->assertLessThanOrEqual(5, count($week));
    }

    public function test_homeroom_teachers_without_a_subject_equal_the_readiness_command(): void
    {
        $one = $this->homeroomOf($this->y10, 'homeroom_teacher', 'igcse');
        $two = $this->homeroomOf($this->y8, 'homeroom_teacher', 'lower_secondary');
        $this->assignTeacher($two, $this->y8, $this->makeSubject('Physics'));
        $this->assertNotNull($one);

        Artisan::call('readiness:homeroom-without-assignments');
        preg_match('/NO subject assignment[^:]*: (\d+)/', Artisan::output(), $m);
        $dash = $this->dash($this->makeUser('admin'));
        $row = collect($dash['todo'])->firstWhere('key', 'homeroom');

        $this->assertSame(1, (int) $m[1]);
        $this->assertStringStartsWith('1 secondary homeroom teacher has', $row['label']);
    }

    // ── Scope ─────────────────────────────────────────────────────────────────

    public function test_a_head_and_a_deputy_see_only_their_own_scope_and_an_admin_everything(): void
    {
        foreach ([$this->y3, $this->y4, $this->y8, $this->y10] as $class) {
            $this->enrolStudent($class);
        }

        $primary = $this->dash($this->leader('head_of_primary', 'primary'));
        $deputy = $this->dash($this->leader('deputy_lower_secondary', 'lower_secondary'));
        $admin = $this->dash($this->makeUser('admin'));

        $this->assertSame(['primary'], array_column($primary['sections'], 'code'));
        // The Students list gives a deputy all secondary sections (User::scopedSections), attendance only the deputy's band: each card follows its own page.
        $this->assertSame(['lower_secondary', 'igcse', 'a_level'], array_column($deputy['sections'], 'code'));
        $this->assertGreaterThanOrEqual(5, count($admin['sections']));
        $this->assertSame('Whole school', $admin['scope']);
        $this->assertSame(2, $primary['cards']['present']['students']);
        $this->assertSame(1, $deputy['cards']['present']['students']);
        $this->assertSame(4, $admin['cards']['present']['students']);
    }

    public function test_only_leaders_get_the_leader_dashboard(): void
    {
        $teacher = $this->homeroomOf($this->y4);
        $this->assertFalse(LeadersDashboard::applies($teacher));
        $this->assertFalse(LeadersDashboard::applies($this->makeUser('accountant')));
        $this->assertFalse(LeadersDashboard::applies($this->makeUser('parent')));
        foreach (['admin', 'super_admin', 'head_of_primary', 'head_of_secondary', 'deputy_lower_secondary', 'deputy_upper_secondary'] as $role) {
            $this->assertTrue(LeadersDashboard::applies($this->makeUser($role)), $role);
        }
    }

    public function test_the_page_serves_the_leader_block_to_leaders_and_not_to_others(): void
    {
        foreach (['admin', 'head_of_primary'] as $role) {
            $this->actingAs($this->makeUser($role, 'primary'))->get('/dashboard')->assertOk()
                ->assertInertia(fn (AssertableInertia $p) => $p->where('kind', 'leader')->missing('teacher')->missing('attendance_cards'));
        }
        $this->actingAs($this->makeUser('accountant'))->get('/dashboard')->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->where('kind', 'plain')->missing('leader'));
    }

    // ── Dashes, privacy and speed ─────────────────────────────────────────────

    public function test_a_day_with_no_term_shows_a_dash_never_zero_percent(): void
    {
        $this->enrolStudent($this->y4);
        $this->travelTo(CarbonImmutable::parse('2027-06-12 09:00:00', 'Africa/Dar_es_Salaam'));

        $present = $this->dash($this->makeUser('admin'))['cards']['present'];

        $this->assertNull($present['pct']);
        $this->assertSame('no_term', $present['state']);
        $this->assertNotNull($present['message']);
    }

    public function test_no_register_today_for_students_on_the_roll_is_not_zero_percent(): void
    {
        $this->enrolStudent($this->y4);

        $present = $this->dash($this->leader('head_of_primary', 'primary'))['cards']['present'];

        $this->assertSame(0, $present['present']);
        $this->assertSame(1, $present['not_recorded']);
    }

    public function test_the_dashboard_holds_counts_only_no_names_of_teachers_or_classes_in_the_homeroom_item(): void
    {
        $teacher = $this->homeroomOf($this->y10, 'homeroom_teacher', 'igcse');
        $this->enrolStudent($this->y10);

        $item = collect($this->dash($this->makeUser('admin'))['todo'])->firstWhere('key', 'homeroom');
        $text = json_encode($item);

        $this->assertStringNotContainsString($teacher->name, $text);
        $this->assertStringNotContainsString($this->y10->display_name, $text);
        $this->assertNull(collect($this->dash($this->leader('head_of_secondary', 'igcse'))['todo'])->firstWhere('key', 'homeroom'));
    }

    public function test_a_leader_without_the_attendance_permission_gets_dashes_for_attendance(): void
    {
        $head = $this->leader('head_of_primary', 'primary');
        UserPermissionRevoke::create(['user_id' => $head->id, 'permission_id' => Permission::findByName('attendance.daily.view')->id, 'revoked_by' => null]);

        $dash = $this->dash($head);

        $this->assertNull($dash['cards']['present']);
        $this->assertNull($dash['cards']['unrecorded']);
        $this->assertSame([], $dash['week']);
    }

    public function test_the_number_of_queries_does_not_grow_with_the_number_of_students(): void
    {
        $admin = $this->makeUser('admin');
        $this->enrolStudent($this->y4);
        $this->dash($admin);
        DB::enableQueryLog();
        $this->dash($admin);
        $small = count(DB::getQueryLog());

        foreach (range(1, 15) as $i) {
            $this->enrolStudent($this->y4);
        }
        DB::flushQueryLog();
        $this->dash($admin);

        $this->assertSame($small, count(DB::getQueryLog()));
    }
}
