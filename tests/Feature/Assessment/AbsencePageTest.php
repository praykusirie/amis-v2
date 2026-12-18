<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Modules\Assessment\Models\NumericScore;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Support\MarksWorld;
use Tests\TestCase;

class AbsencePageTest extends TestCase
{
    use MarksWorld;
    use RefreshDatabase;

    private SchoolClass $class;

    private User $homeroom;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        $this->primaryTerm('midterm');
        $this->class = $this->classOf('Year 3');
        $this->makeSubject('Mathematics', 'primary');
        $this->homeroom = $this->makeUser('homeroom_teacher', 'primary');
        $this->makeHomeroom($this->homeroom, $this->class);
    }

    /** @return array<string, mixed> */
    private function props(TestResponse $response): array
    {
        $props = [];
        $response->assertInertia(function (AssertableInertia $page) use (&$props): void {
            $props = $page->toArray()['props'];
        });

        return $props;
    }

    private function open(User $user, ?SchoolClass $class = null): TestResponse
    {
        return $this->actingAs($user)->get('/assessment/absences'.($class ? '?class_id='.$class->id : ''));
    }

    private function mark(Student $student, string $key, bool $absent, ?User $actor = null)
    {
        return $this->actingAs($actor ?? $this->homeroom)->postJson('/assessment/marks/absence', [
            'level_term_id' => $this->primaryTerm('midterm')->id, 'class_id' => $this->class->id,
            'student_id' => $student->id, 'component_id' => $this->componentId($key, 'Primary Numeric'), 'absent' => $absent,
        ]);
    }

    public function test_the_homeroom_teacher_sees_their_class_with_who_is_absent_and_which_periods_are_open(): void
    {
        $student = $this->enrolStudent($this->class);
        $this->enrolStudent($this->class, 'left');
        $this->mark($student, 'monthly', true)->assertOk()->assertJsonPath('cells.0.status', 'absent');

        $props = $this->props($this->open($this->homeroom, $this->class)->assertOk());
        $sheet = $props['sheet'];

        $this->assertSame([$this->class->id], array_column($props['classes'], 'id'));
        $this->assertSame('ready', $sheet['state']);
        $this->assertSame([true, true, false], array_column($sheet['columns'], 'open'));
        $this->assertCount(1, $sheet['students']);
        $flags = (array) $sheet['students'][0]['absent'];
        $this->assertSame([true, false, false], array_values($flags));
    }

    public function test_without_a_subject_the_whole_class_is_still_covered_and_removed_again(): void
    {
        $student = $this->enrolStudent($this->class);

        $this->mark($student, 'midterm', true)->assertOk()->assertJsonPath('cells.0.status', 'absent');
        $this->assertSame(7, NumericScore::where('status', 'absent')->count());
        $this->mark($student, 'midterm', false)->assertOk()->assertJsonPath('cells.0.status', 'present');
        $this->assertSame(0, NumericScore::where('status', 'absent')->count());
    }

    public function test_only_homeroom_assistant_and_primary_leaders_see_any_class(): void
    {
        $this->enrolStudent($this->class);
        $teacher = $this->makeUser('subject_teacher', 'primary');
        $this->assignTeacher($teacher, $this->class, $this->makeSubject('Mathematics', 'primary'));

        $this->assertSame([], $this->props($this->open($teacher)->assertOk())['classes']);
        $this->open($teacher, $this->class)->assertForbidden();
        $this->open($this->makeUser('head_of_secondary', 'igcse'), $this->class)->assertForbidden();
        $this->open(User::factory()->create())->assertForbidden();
        $this->open($this->homeroom, $this->classOf('Year 3', 'B'))->assertForbidden();
        $this->assertContains($this->class->id, array_column($this->props($this->open($this->makeUser('head_of_primary', 'primary'))->assertOk())['classes'], 'id'));
    }

    public function test_a_closed_term_shows_the_list_read_only(): void
    {
        $this->enrolStudent($this->class);
        $this->primaryTerm()->update(['status' => 'closed']);

        $sheet = $this->props($this->open($this->homeroom, $this->class)->assertOk())['sheet'];

        $this->assertFalse($sheet['editable']);
        $this->assertNotEmpty($sheet['message']);
    }

    public function test_query_count_does_not_grow_with_the_class_size(): void
    {
        $first = $this->enrolStudent($this->class);
        $this->mark($first, 'monthly', true)->assertOk();
        $this->open($this->homeroom, $this->class)->assertOk();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->open($this->homeroom, $this->class)->assertOk();
        $few = count(DB::getQueryLog());

        foreach (range(1, 10) as $i) {
            $this->mark($this->enrolStudent($this->class), 'monthly', true);
        }
        DB::flushQueryLog();
        $this->open($this->homeroom, $this->class)->assertOk();

        $this->assertSame($few, count(DB::getQueryLog()));
    }
}
