<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Subject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Support\MarksWorld;
use Tests\TestCase;

class PrimaryGridPageTest extends TestCase
{
    use MarksWorld;
    use RefreshDatabase;

    private SchoolClass $class;

    private Subject $maths;

    private User $teacher;

    private LevelTerm $primary;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        $this->primary = $this->primaryTerm();
        $this->class = $this->classOf('Year 3');
        $this->maths = $this->makeSubject('Mathematics', 'primary');
        $this->teacher = $this->makeUser('subject_teacher', 'primary');
        $this->assignTeacher($this->teacher, $this->class, $this->maths);
    }

    private function open(User $user, array $query = [])
    {
        $query += ['class_id' => $this->class->id, 'subject_id' => $this->maths->id];

        return $this->actingAs($user)->get('/assessment/marks?'.http_build_query($query));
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

    private function grid(User $user, array $query = []): array
    {
        return $this->props($this->open($user, $query)->assertOk())['grid'];
    }

    public function test_the_primary_grid_has_the_three_periods_and_an_average_and_writes_nothing(): void
    {
        $student = $this->enrolStudent($this->class);
        $this->postMarks($this->teacher, $this->class, $this->maths, [$this->cellFor($student, 'monthly', 67, 0, 'Primary Numeric')], $this->primary)->assertOk();
        $links = LevelTermScheme::count();

        $props = $this->props($this->open($this->teacher)->assertOk());
        $grid = $props['grid'];

        $this->assertSame('ready', $grid['state']);
        $this->assertSame(['monthly', 'midterm', 'endterm'], array_column($grid['columns'], 'key'));
        $this->assertSame([], $grid['parts']);
        $row = $grid['students'][0];
        $monthly = $this->componentId('monthly', 'Primary Numeric');
        $this->assertSame([67, 1], [$row['cells'][$monthly]['value'], $row['cells'][$monthly]['version']]);
        $this->assertSame([67, 'C'], [$row['result']['final'], $row['result']['grade']]);
        $this->assertSame($this->primary->id, $props['term']['id']);
        $this->assertSame($links, LevelTermScheme::count());
    }

    public function test_periods_not_yet_open_are_read_only_for_a_teacher_but_open_for_a_leader(): void
    {
        $this->enrolStudent($this->class);

        $teacher = $this->grid($this->teacher);
        $this->assertSame([true, false, false], array_column($teacher['columns'], 'open'));
        $this->assertTrue($teacher['editable']);

        $head = $this->grid($this->makeUser('head_of_primary', 'primary'));
        $this->assertSame([true, true, true], array_column($head['columns'], 'open'));
    }

    public function test_an_absent_cell_is_marked_and_the_homeroom_teacher_may_mark_absence(): void
    {
        $student = $this->enrolStudent($this->class);
        $homeroom = $this->makeUser('homeroom_teacher', 'primary');
        $this->makeHomeroom($homeroom, $this->class);
        $this->actingAs($homeroom)->postJson('/assessment/marks/absence', [
            'level_term_id' => $this->primary->id, 'class_id' => $this->class->id, 'subject_id' => $this->maths->id,
            'student_id' => $student->id, 'component_id' => $this->componentId('monthly', 'Primary Numeric'), 'absent' => true,
        ])->assertOk();

        $grid = $this->grid($this->teacher);
        $cell = $grid['students'][0]['cells'][$this->componentId('monthly', 'Primary Numeric')];

        $this->assertSame([null, true], [$cell['value'], $cell['absent']]);
    }

    public function test_the_class_list_follows_the_user_and_the_term_follows_the_class(): void
    {
        $this->makeSubject('Physics');
        $admin = $this->makeUser('admin');

        $props = $this->props($this->open($admin));
        $ids = collect($props['classes'])->pluck('id');
        $this->assertTrue($ids->contains($this->class->id));
        $this->assertSame($this->primary->id, $props['term']['id']);

        $head = $this->props($this->open($this->makeUser('head_of_primary', 'primary')));
        $this->assertFalse(collect($head['classes'])->pluck('id')->contains($this->classOf('Year 10')->id));

        $secondary = $this->props($this->open($admin, ['class_id' => $this->classOf('Year 10')->id, 'subject_id' => $this->makeSubject('Physics')->id, 'term' => $this->primary->id]));
        $this->assertSame($this->term->id, $secondary['term']['id']);
    }

    public function test_cpa_subjects_and_other_levels_are_not_offered(): void
    {
        Subject::firstOrCreate(['section_id' => $this->maths->section_id, 'name' => 'Music'], ['subject_type' => 'CPA', 'is_optional' => false, 'is_active' => true]);

        $admin = $this->makeUser('admin');
        $subjects = collect($this->props($this->open($admin))['classes'])->firstWhere('id', $this->class->id)['subjects'];

        $this->assertNotContains('Music', array_column($subjects, 'name'));
        $this->assertContains('Mathematics', array_column($subjects, 'name'));
    }

    public function test_a_teacher_cannot_open_another_primary_class_or_a_secondary_leader_any(): void
    {
        $this->open($this->teacher, ['class_id' => $this->classOf('Year 3', 'B')->id])->assertForbidden();
        $this->open($this->makeUser('head_of_secondary', 'igcse'))->assertForbidden();
        $this->open($this->makeUser('deputy_upper_secondary', 'igcse'))->assertForbidden();
    }

    public function test_a_closed_primary_term_is_read_only(): void
    {
        $this->enrolStudent($this->class);
        $this->primary->update(['status' => 'closed']);

        $grid = $this->grid($this->teacher);

        $this->assertFalse($grid['editable']);
        $this->assertNotEmpty($grid['message']);
    }

    public function test_query_count_does_not_grow_with_the_number_of_students(): void
    {
        $first = $this->enrolStudent($this->class);
        $this->postMarks($this->teacher, $this->class, $this->maths, [$this->cellFor($first, 'monthly', 50, 0, 'Primary Numeric')], $this->primary)->assertOk();
        $this->open($this->teacher)->assertOk();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->open($this->teacher)->assertOk();
        $few = count(DB::getQueryLog());

        foreach (range(1, 12) as $i) {
            $s = $this->enrolStudent($this->class);
            $this->postMarks($this->teacher, $this->class, $this->maths, [$this->cellFor($s, 'monthly', 50, 0, 'Primary Numeric')], $this->primary);
        }
        DB::flushQueryLog();
        $this->open($this->teacher)->assertOk();

        $this->assertSame($few, count(DB::getQueryLog()));
        $this->assertInstanceOf(Student::class, Student::first());
    }

    public function test_an_empty_list_for_a_primary_teacher_with_nothing_assigned_says_why(): void
    {
        $props = $this->props($this->open($this->makeUser('subject_teacher', 'primary'), ['class_id' => '', 'subject_id' => '']));

        $this->assertSame([], $props['classes']);
        $this->assertSame('You have no classes or subjects assigned for this academic year. Ask an administrator.', $props['classes_note']);
    }
}
