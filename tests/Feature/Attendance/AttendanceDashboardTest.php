<?php

namespace Tests\Feature\Attendance;

use App\Models\User;
use App\Modules\Attendance\Models\DailyAttendance;
use App\Modules\Attendance\Models\SchoolClosure;
use App\Modules\Attendance\Support\DashboardPage;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\AttendanceWorld;
use Tests\TestCase;

/** R23 to R26: the day, week and month snapshot, its scope per role, and its fixed query count. Fake school on Wednesday 2027-02-10, 09:00 Dar es Salaam. */
class AttendanceDashboardTest extends TestCase
{
    use AttendanceWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->attendanceSetUp();
    }

    protected function mark(Student $student, SchoolClass $class, string $status, string $date = self::TODAY, ?User $by = null): DailyAttendance
    {
        return DailyAttendance::create([
            'class_id' => $class->id, 'student_id' => $student->id, 'term_id' => $this->termRow->id, 'attendance_date' => $date,
            'status' => $status, 'recorded_by' => $by?->id, 'version' => 1,
        ]);
    }

    /** @return array<string, mixed> */
    protected function snapshot(User $user, string $view = 'day', string $date = self::TODAY): array
    {
        return app(DashboardPage::class)->snapshot($user, $view, $date);
    }

    /** @return array<string, mixed> the row of one class */
    protected function rowOf(array $snapshot, SchoolClass $class): array
    {
        return collect($snapshot['rows'])->firstWhere('class_id', $class->id);
    }

    public function test_r23_the_day_snapshot_counts_each_class_and_names_who_recorded(): void
    {
        $teacher = $this->homeroomOf($this->y3);
        $s = [$this->enrolStudent($this->y3), $this->enrolStudent($this->y3), $this->enrolStudent($this->y3), $this->enrolStudent($this->y3), $this->enrolStudent($this->y3)];
        $this->mark($s[0], $this->y3, 'present', by: $teacher);
        $this->mark($s[1], $this->y3, 'present', by: $teacher);
        $this->mark($s[2], $this->y3, 'absent', by: $teacher);
        $this->mark($s[3], $this->y3, 'late', by: $teacher);
        // the fifth child is not recorded
        $this->enrolStudent($this->y4);

        $snap = $this->snapshot($this->makeUser('admission_officer'));
        $row = $this->rowOf($snap, $this->y3);

        $this->assertSame('ready', $snap['state']);
        $this->assertSame([5, 2, 1, 1, 0, 1], [$row['students'], $row['present'], $row['absent'], $row['late'], $row['excused'], $row['not_recorded']]);
        $this->assertSame(40, $row['pct_present'], 'present 2 of 5 students, whole number, late is not present (as v1)');
        $this->assertSame($teacher->name, $row['recorded_by']);
        $this->assertNotNull($row['updated_at']);

        $other = $this->rowOf($snap, $this->y4);
        $this->assertSame([1, 0, 1, 0, null], [$other['students'], $other['present'], $other['not_recorded'], 0, $other['recorded_by']]);
        $this->assertSame(0, $other['pct_present']);
        $this->assertNull($this->rowOf($snap, $this->y10)['pct_present'], 'a class with no students has no percentage');
        $this->assertSame(6, $snap['totals']['students']);
        $this->assertSame(2, $snap['totals']['present']);
    }

    public function test_r23_a_student_who_left_is_not_counted_and_a_non_school_day_has_no_rows(): void
    {
        $a = $this->enrolStudent($this->y3);
        $gone = $this->enrolStudent($this->y3);
        Enrollment::where('student_id', $gone->id)->update(['status' => 'left', 'ends_on' => '2027-02-09']);
        $reception = $this->makeUser('admission_officer');

        $this->assertSame(1, $this->rowOf($this->snapshot($reception), $this->y3)['students']);
        $this->assertSame('non_school', $this->snapshot($reception, 'day', '2027-02-06')['state']);
        SchoolClosure::create(['start_date' => '2027-02-09', 'end_date' => '2027-02-09', 'reason' => 'Holiday']);
        $closed = $this->snapshot($reception, 'day', '2027-02-09');
        $this->assertSame(['non_school', []], [$closed['state'], $closed['rows']]);
        $this->assertSame('no_term', $this->snapshot($reception, 'day', '2026-12-01')['state']);
        $this->assertSame('future', $this->snapshot($reception, 'day', '2027-02-11')['state']);
        $this->assertNotNull($a);
    }

    public function test_r24_week_and_month_give_one_row_per_school_day_with_the_roll_of_that_day(): void
    {
        $reception = $this->makeUser('admission_officer');
        $a = $this->enrolStudent($this->y3);
        $b = $this->enrolStudent($this->y3);
        Enrollment::where('student_id', $b->id)->update(['starts_on' => '2027-02-09']); // joins on Tuesday
        $this->mark($a, $this->y3, 'present', '2027-02-08');
        $this->mark($a, $this->y3, 'absent', '2027-02-09');
        $this->mark($b, $this->y3, 'present', '2027-02-09');
        SchoolClosure::create(['start_date' => '2027-02-05', 'end_date' => '2027-02-05', 'reason' => 'Holiday']);

        $week = $this->snapshot($reception, 'week', '2027-02-10');
        $this->assertSame(['2027-02-08', '2027-02-09', '2027-02-10'], array_column($week['rows'], 'date'), 'Monday to today; no future days');
        $this->assertSame([1, 1, 0, 0], [$week['rows'][0]['students'], $week['rows'][0]['present'], $week['rows'][0]['absent'], $week['rows'][0]['not_recorded']]);
        $this->assertSame([2, 1, 1, 0, 50], [$week['rows'][1]['students'], $week['rows'][1]['present'], $week['rows'][1]['absent'], $week['rows'][1]['not_recorded'], $week['rows'][1]['pct_present']]);
        $this->assertSame([2, 0, 2], [$week['rows'][2]['students'], $week['rows'][2]['present'], $week['rows'][2]['not_recorded']]);

        $month = $this->snapshot($reception, 'month', '2027-02-10');
        $this->assertNotContains('2027-02-05', array_column($month['rows'], 'date'), 'a closure is not a school day');
        $this->assertNotContains('2027-02-06', array_column($month['rows'], 'date'), 'a weekend is not a school day');
        $this->assertSame('2027-02-01', $month['rows'][0]['date']);
        $this->assertSame(['2027-02-08', '2027-02-09', '2027-02-10'], array_slice(array_column($month['rows'], 'date'), -3));
    }

    public function test_r24_the_week_and_month_views_open_over_http_with_their_period(): void
    {
        $reception = $this->makeUser('admission_officer');
        foreach ([['week', '8 Feb to 14 Feb 2027'], ['month', 'February 2027'], ['day', 'Wednesday 10 February 2027']] as [$view, $label]) {
            $this->actingAs($reception)->get("/attendance/dashboard?view=$view&date=2027-02-10")
                ->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('attendance/dashboard/index')->where('view', $view)->where('period.label', $label)->missing('snapshot'));
        }
        $this->actingAs($reception)->get('/attendance/dashboard?date=2027-03-30')->assertInertia(fn ($p) => $p->where('date', self::TODAY), 'a future date is brought back to today');
        $this->actingAs($reception)->get('/attendance/dashboard?view=year')->assertSessionHasErrors('view');
    }

    public function test_r25_each_role_sees_only_its_own_classes(): void
    {
        $four = [$this->y3, $this->y4, $this->y8, $this->y10];
        foreach ($four as $c) {
            $this->enrolStudent($c);
        }
        $inSections = fn (string ...$codes) => SchoolClass::where('is_active', true)->whereHas('yearGroup.section', fn ($q) => $q->whereIn('code', $codes))->pluck('id')->all();
        $everyClass = SchoolClass::where('is_active', true)->pluck('id')->all();
        $deputyWide = $this->makeUser('deputy_lower_secondary', 'lower_secondary');
        $deputyWide->givePermissionTo(Permission::findByName('deputy.all_classes'));
        $subjectTeacher = $this->makeUser('subject_teacher', 'igcse');
        $this->assignTeacher($subjectTeacher, $this->y10, $this->makeSubject());
        $users = [
            'super_admin' => [$this->makeUser('super_admin'), $everyClass],
            'admin' => [$this->makeUser('admin'), $everyClass],
            'reception' => [$this->makeUser('admission_officer'), $everyClass],
            'head_of_primary' => [$this->makeUser('head_of_primary', 'primary'), $inSections('primary')],
            'head_of_secondary' => [$this->makeUser('head_of_secondary', 'lower_secondary', 'igcse', 'a_level'), $inSections('lower_secondary', 'igcse', 'a_level')],
            'deputy_lower' => [$this->makeUser('deputy_lower_secondary', 'lower_secondary'), $inSections('lower_secondary')],
            'deputy_upper' => [$this->makeUser('deputy_upper_secondary', 'igcse', 'a_level'), $inSections('igcse', 'a_level')],
            'deputy_all_classes' => [$deputyWide, $everyClass],
            'homeroom_y3' => [$this->homeroomOf($this->y3), [$this->y3->id]],
            'assistant_y3' => [$this->homeroomOf($this->y3, 'assistant_teacher'), [$this->y3->id]],
            'homeroom_y10' => [$this->homeroomOf($this->y10, 'homeroom_teacher', 'igcse'), [$this->y10->id]],
            'subject_teacher' => [$subjectTeacher, []],
            'accountant' => [$this->makeUser('accountant'), []],
            'exam_reviewer' => [$this->makeUser('exam_reviewer'), []],
            'print_coordinator' => [$this->makeUser('print_coordinator'), []],
            'parent' => [$this->makeUser('parent'), []],
        ];

        foreach ($users as $name => [$user, $expected]) {
            $user = $user->fresh();
            $this->assertEqualsCanonicalizing($expected, array_column($this->snapshot($user, 'day')['rows'], 'class_id'), "$name: day view lists exactly its classes");
            $mine = count(array_intersect($expected, array_map(fn ($c) => $c->id, $four)));
            foreach (['week', 'month'] as $view) {
                $rows = $this->snapshot($user, $view)['rows'];
                $this->assertSame($mine, $rows === [] ? 0 : end($rows)['students'], "$name: $view counts only the students of its own classes");
            }
        }
    }

    public function test_r25_a_person_without_the_view_permission_is_refused_the_page_and_the_history(): void
    {
        $student = $this->enrolStudent($this->y3);
        foreach (['accountant', 'parent', 'print_coordinator'] as $role) {
            $user = $this->makeUser($role);
            $this->actingAs($user)->get('/attendance/dashboard')->assertForbidden();
            $this->actingAs($user)->getJson("/attendance/students/{$student->id}/history")->assertForbidden();
        }
    }

    public function test_r25_a_guest_is_sent_to_sign_in(): void
    {
        $this->get('/attendance/dashboard')->assertRedirect('/login');
    }

    public function test_r26_the_day_week_and_month_queries_do_not_grow_with_the_number_of_classes(): void
    {
        $admin = $this->makeUser('admin');
        $yearGroupId = $this->y3->year_group_id;
        $measure = function (string $view) use ($admin): int {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->snapshot(User::findOrFail($admin->id), $view);
            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $count;
        };
        $addClasses = function (int $n, string $prefix) use ($yearGroupId): void {
            for ($i = 0; $i < $n; $i++) {
                $class = SchoolClass::factory()->create(['year_group_id' => $yearGroupId, 'stream' => $prefix.$i]);
                $student = $this->enrolStudent($class);
                $this->mark($student, $class, 'absent');
                $this->mark($this->enrolStudent($class), $class, 'present', by: $this->makeUser('admin'));
            }
        };

        $addClasses(3, 'a');
        $few = [$measure('day'), $measure('week'), $measure('month')];
        $addClasses(27, 'b');
        $many = [$measure('day'), $measure('week'), $measure('month')];

        $this->assertSame($few, $many, 'the same number of queries for 3 and for 30 more classes');
        $this->assertLessThan(20, max($many));
        $this->assertGreaterThanOrEqual(30, count($this->snapshot($admin, 'day')['rows']));
    }

    public function test_r26_reads_write_nothing_and_log_no_names(): void
    {
        $a = $this->enrolStudent($this->y3);
        $this->mark($a, $this->y3, 'absent');
        $reception = $this->makeUser('admission_officer');
        $before = [DailyAttendance::count(), AuditEvent::count()];

        $this->actingAs($reception)->get('/attendance/dashboard?view=week')->assertOk();
        $this->actingAs($reception)->getJson("/attendance/students/{$a->id}/history")->assertOk();
        $this->snapshot($reception);

        $this->assertSame($before, [DailyAttendance::count(), AuditEvent::count()], 'dashboard and history reads add no rows and no audit entries');
    }

    public function test_r26_the_clock_is_dar_es_salaam_for_today(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-02-09 23:30:00', 'UTC')); // 02:30 on the 10th in Dar es Salaam
        $reception = $this->makeUser('admission_officer');
        $this->enrolStudent($this->y3);

        $this->actingAs($reception)->get('/attendance/dashboard')->assertInertia(fn ($p) => $p->where('today', '2027-02-10')->where('date', '2027-02-10'));
        $this->assertSame(1, $this->snapshot($reception, 'day', '2027-02-10')['totals']['students']);
    }
}
