<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Assessment\Models\SchemeComponent;
use App\Modules\Assessment\Models\YearGroupSchemeDefault;
use App\Modules\Assessment\Support\MarkInput;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\StudentSubject;
use App\Modules\Core\Models\Subject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Support\MarksWorld;
use Tests\TestCase;

class MarkGridPageTest extends TestCase
{
    use MarksWorld;
    use RefreshDatabase;

    private SchoolClass $class;

    private Subject $subject;

    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        $this->class = $this->classOf('Year 10');
        $this->subject = $this->makeSubject();
        $this->teacher = $this->makeUser('subject_teacher', 'igcse');
        $this->assignTeacher($this->teacher, $this->class, $this->subject);
    }

    private function open(User $user, array $query = [])
    {
        $query += ['class_id' => $this->class->id, 'subject_id' => $this->subject->id];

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

    public function test_the_grid_lists_the_class_with_columns_and_results_and_writes_nothing(): void
    {
        $student = $this->enrolStudent($this->class);
        $this->enrolStudent($this->class, 'left');
        $this->enrolStudent($this->classOf('Year 10', 'B'));
        $this->postMarks($this->makeUser('admin'), $this->class, $this->subject, [
            $this->cellFor($student, 'cl1', 80), $this->cellFor($student, 'cl2', 80), $this->cellFor($student, 'cl3', 80),
            $this->cellFor($student, 'midterm', 60), $this->cellFor($student, 'endterm', 70),
        ])->assertOk();
        $links = LevelTermScheme::count();

        $grid = $this->grid($this->teacher);

        $this->assertSame('ready', $grid['state']);
        $this->assertTrue($grid['editable']);
        $this->assertSame(['cl1', 'cl2', 'cl3', 'midterm', 'endterm'], array_column($grid['columns'], 'key'));
        $this->assertSame(['classwork', 'midterm', 'endterm'], array_column($grid['parts'], 'key'));
        $this->assertCount(1, $grid['students']);
        $row = $grid['students'][0];
        $this->assertSame($student->id, $row['id']);
        $this->assertSame([80, 1], [$row['cells'][$this->componentId('cl1')]['value'], $row['cells'][$this->componentId('cl1')]['version']]);
        $this->assertSame([70, 'B'], [$row['result']['final'], $row['result']['grade']]);
        $this->assertSame($links, LevelTermScheme::count());
    }

    public function test_every_column_says_the_range_the_server_enforces_and_the_weight_the_scheme_gives(): void
    {
        $this->enrolStudent($this->class);
        $grid = $this->grid($this->teacher);
        $weights = SchemeComponent::whereIn('key', array_column($grid['columns'], 'key'))
            ->orderBy('id')->get()->unique('key')->pluck('weight', 'key');

        foreach ($grid['columns'] as $column) {
            $this->assertSame(MarkInput::MAX, $column['max']);
            $this->assertEquals((float) $weights[$column['key']], (float) $column['weight']);
        }
        $this->assertSame(100, $grid['columns'][0]['max']);
    }

    public function test_before_any_mark_the_columns_come_from_the_default_and_no_link_is_made(): void
    {
        $this->enrolStudent($this->class);

        $grid = $this->grid($this->teacher);

        $this->assertSame(5, count($grid['columns']));
        $this->assertSame(0, LevelTermScheme::count());
    }

    public function test_a_year_group_with_no_default_gets_a_clear_message(): void
    {
        YearGroupSchemeDefault::where('year_group_id', $this->class->year_group_id)->delete();

        $grid = $this->grid($this->teacher);

        $this->assertSame('no_scheme', $grid['state']);
        $this->assertStringContainsString('Year 10', $grid['message']);
        $this->assertFalse($grid['editable']);
    }

    public function test_an_empty_class_says_so(): void
    {
        $this->assertSame('no_students', $this->grid($this->teacher)['state']);
    }

    public function test_a_student_moved_mid_term_shows_in_the_new_class_with_their_marks(): void
    {
        $classB = $this->classOf('Year 10', 'B');
        $student = $this->enrolStudent($this->class);
        $this->postMarks($this->teacher, $this->class, $this->subject, [$this->cellFor($student, 'cl1', 80)])->assertOk();
        Enrollment::where('student_id', $student->id)->update(['status' => 'transferred']);
        Enrollment::factory()->create(['student_id' => $student->id, 'class_id' => $classB->id, 'academic_year_id' => $this->year->id]);
        $newTeacher = $this->makeUser('subject_teacher', 'igcse');
        $this->assignTeacher($newTeacher, $classB, $this->subject);

        $new = $this->grid($newTeacher, ['class_id' => $classB->id]);

        $this->assertSame(80, $new['students'][0]['cells'][$this->componentId('cl1')]['value']);
        $this->assertTrue($new['editable']);
        $this->assertSame('no_students', $this->grid($this->teacher)['state']);
    }

    public function test_an_elective_lists_only_the_students_taking_it(): void
    {
        $art = $this->makeSubject('Art', 'igcse', true);
        $this->assignTeacher($this->teacher, $this->class, $art);
        $taker = $this->enrolStudent($this->class);
        $this->enrolStudent($this->class);
        StudentSubject::create(['student_id' => $taker->id, 'subject_id' => $art->id, 'class_id' => $this->class->id, 'academic_year_id' => $this->year->id]);

        $grid = $this->grid($this->teacher, ['subject_id' => $art->id]);

        $this->assertSame([$taker->id], array_column($grid['students'], 'id'));
    }

    public function test_the_class_and_subject_lists_hold_only_what_the_user_may_open(): void
    {
        $chemistry = $this->makeSubject('Chemistry');
        $this->assignTeacher($this->teacher, $this->classOf('Year 11'), $chemistry);

        $props = $this->props($this->open($this->teacher));
        $pairs = collect($props['classes'])->flatMap(fn ($c) => collect($c['subjects'])->map(fn ($s) => [$c['id'], $s['id']]))->all();

        $this->assertEqualsCanonicalizing([[$this->class->id, $this->subject->id], [$this->classOf('Year 11')->id, $chemistry->id]], $pairs);

        $this->makeSubject('Maths 8', 'lower_secondary');
        $this->makeSubject('Mathematics', 'primary');
        $admin = $this->makeUser('admin');
        $adminPairs = collect($this->props($this->open($admin))['classes']);
        $this->assertTrue($adminPairs->contains('id', $this->classOf('Year 8')->id));
        $this->assertTrue($adminPairs->contains('id', $this->classOf('Year 3')->id));
        $this->assertFalse(collect($this->props($this->open($this->makeUser('head_of_secondary', 'igcse')))['classes'])->contains('id', $this->classOf('Year 3')->id));
    }

    public function test_an_empty_class_list_says_why_when_no_secondary_classes_exist(): void
    {
        SchoolClass::query()->update(['is_active' => false]);

        $props = $this->props($this->open($this->makeUser('admin'), ['class_id' => '', 'subject_id' => '']));

        $this->assertSame([], $props['classes']);
        $this->assertSame('No classes have been created yet. An administrator can add them under Classes.', $props['classes_note']);
    }

    public function test_an_empty_class_list_says_why_when_the_person_has_nothing_assigned(): void
    {
        $nobody = $this->makeUser('subject_teacher', 'igcse');

        $props = $this->props($this->open($nobody, ['class_id' => '', 'subject_id' => '']));

        $this->assertSame([], $props['classes']);
        $this->assertSame('You have no classes or subjects assigned for this academic year. Ask an administrator.', $props['classes_note']);
    }

    public function test_an_empty_class_list_says_why_when_no_subjects_are_set_up(): void
    {
        Subject::query()->update(['is_active' => false]);

        $props = $this->props($this->open($this->makeUser('admin'), ['class_id' => '', 'subject_id' => '']));

        $this->assertSame([], $props['classes']);
        $this->assertSame('No subjects have been set up for this section yet.', $props['classes_note']);
    }

    public function test_there_is_no_note_when_the_person_has_classes(): void
    {
        $this->assertNull($this->props($this->open($this->teacher))['classes_note']);
    }

    public function test_a_teacher_cannot_open_another_class_or_subject(): void
    {
        $this->open($this->teacher, ['class_id' => $this->classOf('Year 10', 'B')->id])->assertForbidden();
        $this->open($this->teacher, ['subject_id' => $this->makeSubject('Chemistry')->id])->assertForbidden();
        $this->open(User::factory()->create())->assertForbidden();
    }

    public function test_a_deputy_sees_other_bands_read_only_and_a_teacher_with_no_class_sees_an_empty_list(): void
    {
        $this->enrolStudent($this->class);
        $deputy = $this->makeUser('deputy_lower_secondary', 'lower_secondary');

        $grid = $this->grid($deputy);

        $this->assertFalse($grid['editable']);
        $this->assertCount(1, $grid['students']);
        $this->assertSame([], $this->props($this->open($this->makeUser('subject_teacher', 'igcse'), ['class_id' => '', 'subject_id' => '']))['classes']);
    }

    public function test_a_closed_term_is_read_only_and_a_window_makes_a_past_term_editable(): void
    {
        $this->enrolStudent($this->class);
        Carbon::setTestNow('2026-12-17 10:00:00 UTC');
        $past = $this->pastTerm('2026-12-17 20:59:59');

        $open = $this->grid($this->teacher, ['term' => $past->id]);
        $this->assertTrue($open['editable']);

        Carbon::setTestNow('2026-12-17 20:59:59 UTC');
        $shut = $this->grid($this->teacher, ['term' => $past->id]);
        $this->assertFalse($shut['editable']);
        $this->assertNotEmpty($shut['message']);
        $this->assertCount(1, $shut['students']);
    }

    public function test_the_term_filter_lists_secondary_terms_with_the_current_one_marked(): void
    {
        $this->pastTerm();

        $props = $this->props($this->open($this->teacher));

        $this->assertCount(2, $props['terms']);
        $this->assertSame($this->term->id, $props['term']['id']);
        $this->assertTrue(collect($props['terms'])->firstWhere('id', $this->term->id)['current']);
    }

    public function test_query_count_does_not_grow_with_the_number_of_students(): void
    {
        $first = $this->enrolStudent($this->class);
        $this->postMarks($this->teacher, $this->class, $this->subject, [$this->cellFor($first, 'cl1', 50)])->assertOk();
        $this->open($this->teacher)->assertOk();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->open($this->teacher)->assertOk();
        $few = count(DB::getQueryLog());

        foreach (range(1, 12) as $i) {
            $s = $this->enrolStudent($this->class);
            $this->postMarks($this->teacher, $this->class, $this->subject, [$this->cellFor($s, 'cl1', 50)]);
        }
        DB::flushQueryLog();
        $this->open($this->teacher)->assertOk();
        $many = count(DB::getQueryLog());

        $this->assertSame($few, $many);
        $this->assertInstanceOf(Student::class, Student::first());
    }

    public function test_the_page_renders_for_the_inertia_component(): void
    {
        $this->open($this->teacher)->assertInertia(fn (AssertableInertia $p) => $p->component('assessment/marks/index'));
    }
}
