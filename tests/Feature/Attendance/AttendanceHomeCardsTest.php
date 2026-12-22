<?php

namespace Tests\Feature\Attendance;

use App\Modules\Attendance\Models\DailyAttendance;
use App\Modules\Attendance\Support\HomeCards;
use App\Modules\Core\Models\Student;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Support\AttendanceWorld;
use Tests\TestCase;

/** R30: the role home cards on the dashboard page. */
class AttendanceHomeCardsTest extends TestCase
{
    use AttendanceWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->attendanceSetUp();
    }

    /** @return array<string, array<string, string>> cards by key */
    private function cards($user): array
    {
        return collect(app(HomeCards::class)->for($user->fresh()))->keyBy('key')->all();
    }

    private function mark(Student $student, string $status, $class = null): void
    {
        DailyAttendance::create(['class_id' => ($class ?? $this->y3)->id, 'student_id' => $student->id, 'term_id' => $this->termRow->id, 'attendance_date' => self::TODAY, 'status' => $status, 'version' => 1]);
    }

    public function test_r30_a_teacher_sees_how_many_of_their_classes_still_need_a_register_today(): void
    {
        $teacher = $this->homeroomOf($this->y3);
        $a = $this->enrolStudent($this->y3);
        $this->enrolStudent($this->y3);

        $card = $this->cards($teacher)['to_record'];
        $this->assertSame(['1', '/attendance/register'], [$card['value'], $card['href']]);

        $this->mark($a, 'present');
        $this->assertSame('1', $this->cards($teacher)['to_record']['value'], 'one child still has no record');
        $this->mark(Student::where('id', '!=', $a->id)->first(), 'absent');
        $this->assertSame('0', $this->cards($teacher)['to_record']['value']);
        $this->assertSame(['to_record'], array_keys($this->cards($teacher)), 'a teacher gets no leader or reception card');
    }

    public function test_r30_heads_and_deputies_see_the_unrecorded_class_count_and_only_for_their_classes(): void
    {
        $this->enrolStudent($this->y3);
        $this->enrolStudent($this->y4);
        $this->enrolStudent($this->y8);
        $this->travelTo(CarbonImmutable::parse(self::TODAY.' 10:30:00', 'Africa/Dar_es_Salaam'));
        $this->termRow->update(['start_date' => '2027-02-10']);

        $this->assertSame('2', $this->cards($this->makeUser('head_of_primary', 'primary'))['unrecorded']['value']);
        $this->assertSame('1', $this->cards($this->makeUser('deputy_lower_secondary', 'lower_secondary'))['unrecorded']['value']);
        $this->assertSame('1', $this->cards($this->makeUser('head_of_secondary', 'lower_secondary', 'igcse'))['unrecorded']['value']);
    }

    public function test_r30_reception_sees_the_snapshot_and_other_roles_see_no_attendance_card(): void
    {
        $a = $this->enrolStudent($this->y3);
        $this->enrolStudent($this->y3);
        $this->mark($a, 'present');

        $card = $this->cards($this->makeUser('admission_officer'))['snapshot'];
        $this->assertSame(['50%', '/attendance/dashboard'], [$card['value'], $card['href']]);
        $this->assertStringContainsString('1 of 2 students present', $card['hint']);
        foreach (['accountant', 'parent', 'print_coordinator', 'exam_reviewer'] as $role) {
            $this->assertSame([], $this->cards($this->makeUser($role)), "$role gets no attendance card");
        }
    }

    public function test_r30_the_home_page_defers_the_cards_and_stays_open_to_everyone(): void
    {
        foreach (['homeroom_teacher', 'accountant'] as $role) {
            $this->actingAs($this->makeUser($role))->get('/dashboard')->assertOk()
                ->assertInertia(fn (AssertableInertia $p) => $p->component('dashboard')->missing('attendance_cards'));
        }
    }
}
