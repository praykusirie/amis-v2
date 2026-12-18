<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Modules\Assessment\Models\CpaRating;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Support\MarksWorld;
use Tests\TestCase;

class CpaGridPageTest extends TestCase
{
    use MarksWorld;
    use RefreshDatabase;

    private SchoolClass $class;

    private Subject $music;

    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        $this->primaryTerm();
        $this->class = $this->classOf('Year 3');
        $this->music = Subject::where('name', 'Music')->firstOrFail();
        $this->teacher = $this->makeUser('subject_teacher', 'primary');
        $this->assignTeacher($this->teacher, $this->class, $this->music);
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

    private function open(User $user, ?SchoolClass $class = null, ?Subject $subject = null): TestResponse
    {
        $query = ['class_id' => ($class ?? $this->class)->id, 'subject_id' => ($subject ?? $this->music)->id];

        return $this->actingAs($user)->get('/assessment/cpa?'.http_build_query($query));
    }

    public function test_a_teacher_sees_the_criteria_options_and_students_of_their_subject(): void
    {
        $student = $this->enrolStudent($this->class);
        $this->enrolStudent($this->class, 'left');
        $criterion = $this->criteriaOf('Music')[0];
        CpaRating::factory()->create(['student_id' => $student->id, 'criterion_id' => $criterion, 'level_term_id' => $this->primaryTerm()->id, 'rating_option_id' => $this->cpaOption('Proficient'), 'version' => 3]);

        $props = $this->props($this->open($this->teacher)->assertOk());
        $grid = $props['grid'];

        $this->assertSame('ready', $grid['state']);
        $this->assertTrue($grid['editable']);
        $this->assertSame(['Rhythm & Timing', 'Expression & Creativity', 'Participation & Engagement'], array_column($grid['columns'], 'name'));
        $this->assertSame(['Needs Improvement', 'Developing', 'Proficient'], array_column($grid['options'], 'label'));
        $this->assertCount(1, $grid['students']);
        $this->assertEquals(['option_id' => $this->cpaOption('Proficient'), 'version' => 3], $grid['students'][0]['cells'][$criterion]);
        $this->assertSame([['id' => $this->class->id, 'name' => 'Year 3 A', 'subjects' => [['id' => $this->music->id, 'name' => 'Music']]]], $props['classes']);
    }

    public function test_a_leader_sees_every_primary_class_with_the_subjects_offered_there(): void
    {
        $props = $this->props($this->open($this->makeUser('head_of_primary', 'primary'))->assertOk());
        $byName = collect($props['classes'])->keyBy('name');

        $this->assertSame(['Art', 'Music', 'PE'], collect($byName['Year 3 A']['subjects'])->pluck('name')->sort()->values()->all());
        $this->assertSame(['Art', 'PE'], collect($byName['Year 1 A']['subjects'])->pluck('name')->sort()->values()->all());
        $this->assertArrayNotHasKey('Senior A', $byName->all());
        $this->assertArrayNotHasKey('Year 8 A', $byName->all());
    }

    public function test_a_closed_term_shows_the_ratings_read_only(): void
    {
        $this->enrolStudent($this->class);
        $this->primaryTerm()->update(['status' => 'closed']);

        $grid = $this->props($this->open($this->teacher)->assertOk())['grid'];

        $this->assertFalse($grid['editable']);
        $this->assertNotEmpty($grid['message']);
        $this->assertCount(1, $grid['students']);
    }

    public function test_pages_are_refused_to_anyone_who_may_not_enter_that_class_and_subject(): void
    {
        $numeric = $this->makeUser('subject_teacher', 'primary');
        $this->assignTeacher($numeric, $this->class, $this->makeSubject('Mathematics', 'primary'));

        $this->open($numeric)->assertForbidden();
        $this->open($this->makeUser('homeroom_teacher', 'primary'))->assertForbidden();
        $this->open($this->makeUser('head_of_secondary', 'igcse'))->assertForbidden();
        $this->open($this->teacher, $this->classOf('Year 4'))->assertForbidden();
        $this->open($this->makeUser('head_of_primary', 'primary'), $this->classOf('Year 1'))->assertStatus(403);
        $this->actingAs(User::factory()->create())->get('/assessment/cpa')->assertForbidden();
    }

    public function test_an_empty_class_list_says_why(): void
    {
        $nobody = $this->makeUser('subject_teacher', 'primary');

        $props = $this->props($this->actingAs($nobody)->get('/assessment/cpa')->assertOk());

        $this->assertSame([], $props['classes']);
        $this->assertSame('You have no classes or subjects assigned for this academic year. Ask an administrator.', $props['classes_note']);
    }

    public function test_the_page_does_not_query_more_with_a_bigger_class(): void
    {
        $this->enrolStudent($this->class);
        $this->open($this->teacher)->assertOk();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->open($this->teacher)->assertOk();
        $few = count(DB::getQueryLog());

        foreach (range(1, 10) as $i) {
            $student = $this->enrolStudent($this->class);
            CpaRating::factory()->create(['student_id' => $student->id, 'criterion_id' => $this->criteriaOf('Music')[0], 'level_term_id' => $this->primaryTerm()->id, 'rating_option_id' => $this->cpaOption('Developing')]);
        }
        DB::flushQueryLog();
        $this->open($this->teacher)->assertOk();

        $this->assertSame($few, count(DB::getQueryLog()));
    }
}
