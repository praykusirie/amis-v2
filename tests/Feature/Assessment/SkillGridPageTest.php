<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Assessment\Models\SkillRating;
use App\Modules\Core\Models\SchoolClass;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Support\MarksWorld;
use Tests\TestCase;

class SkillGridPageTest extends TestCase
{
    use MarksWorld;
    use RefreshDatabase;

    private SchoolClass $class;

    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        $this->primaryTerm();
        $this->class = $this->classOf('Nursery', null);
        $this->teacher = $this->makeUser('homeroom_teacher', 'early_years');
        $this->makeHomeroom($this->teacher, $this->class);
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
        return $this->actingAs($user)->get('/assessment/skills?'.http_build_query(['class_id' => ($class ?? $this->class)->id]));
    }

    public function test_a_homeroom_teacher_sees_categories_competencies_options_and_students_of_their_class(): void
    {
        $student = $this->enrolStudent($this->class);
        $this->enrolStudent($this->class, 'left');
        $skills = $this->skillCompetencyIds('Skill-3');
        SkillRating::factory()->create(['student_id' => $student->id, 'competency_id' => $skills[0], 'level_term_id' => $this->primaryTerm()->id, 'rating_option_id' => $this->skillOption('Secure', 'Skill-3'), 'version' => 3]);

        $grid = $this->props($this->open($this->teacher)->assertOk())['grid'];

        $this->assertSame(['ready', true], [$grid['state'], $grid['editable']]);
        $this->assertSame(['Literacy Skills', 'Numeracy Skills', 'General Knowledge', 'Cognitive Development', 'Personal & Social Development'], array_column($grid['categories'], 'name'));
        $this->assertSame([5, 4, 4, 4, 3], array_map(fn ($c) => count($c['competencies']), $grid['categories']));
        $this->assertSame($skills, array_merge(...array_map(fn ($c) => array_column($c['competencies'], 'id'), $grid['categories'])));
        $this->assertSame(['id', 'label', 'name'], array_keys($grid['categories'][0]['competencies'][0]));
        $this->assertCount(1, $grid['students']);
        $this->assertSame(['option_id' => $this->skillOption('Secure', 'Skill-3'), 'version' => 3], $grid['students'][0]['cells'][$skills[0]]);
        $this->assertSame(0, $grid['students'][0]['hidden_count']);
    }

    public function test_the_options_follow_each_scales_display_order_for_both_tracks(): void
    {
        $three = $this->props($this->open($this->teacher)->assertOk())['grid']['options'];
        $this->assertSame(['Emerging', 'Developing', 'Secure'], array_column($three, 'label'));

        $senior = $this->classOf('Senior', 'A');
        $four = $this->props($this->open($this->makeUser('head_of_primary', 'early_years'), $senior)->assertOk())['grid']['options'];
        $this->assertSame(['Exceeding Expectations', 'Meeting Expectations', 'Developing', 'Emerging'], array_column($four, 'label'));
        // The Skill-4 percentages are printed legend text only.
        $this->assertSame(['85% – 100%', '70% – 84%', '50% – 69%', 'Below 50%'], array_column($four, 'legend'));
    }

    public function test_the_page_has_the_current_term_only_and_no_numeric_overall(): void
    {
        $this->enrolStudent($this->class);

        $props = $this->props($this->open($this->teacher)->assertOk());

        $this->assertSame(['id' => $this->primaryTerm()->id, 'current' => true], $props['term']);
        $this->assertSame(['id', 'name', 'admission_number', 'cells', 'hidden_count', 'locked'], array_keys($props['grid']['students'][0]));
        $this->assertArrayNotHasKey('score', $props['grid']);
    }

    public function test_opening_a_sheet_creates_no_term_link(): void
    {
        $before = LevelTermScheme::count();
        $this->enrolStudent($this->class);

        $this->open($this->teacher)->assertOk();

        $this->assertSame($before, LevelTermScheme::count());
    }

    public function test_a_closed_term_is_read_only_with_the_reason(): void
    {
        $this->enrolStudent($this->class);
        $this->primaryTerm()->update(['status' => 'closed']);

        $grid = $this->props($this->open($this->teacher)->assertOk())['grid'];

        $this->assertFalse($grid['editable']);
        $this->assertStringContainsString('closed', $grid['message']);
    }

    public function test_ratings_from_another_scheme_are_kept_not_shown_and_counted(): void
    {
        $student = $this->enrolStudent($this->class);
        $term = $this->primaryTerm();
        $junior = $this->skillCompetencyIds('Skill-4');
        // Rated as a Junior earlier in the term; now in Nursery, whose scheme has other competencies.
        SkillRating::factory()->create(['student_id' => $student->id, 'competency_id' => $junior[0], 'level_term_id' => $term->id, 'rating_option_id' => $this->skillOption('Emerging', 'Skill-4')]);
        SkillRating::factory()->create(['student_id' => $student->id, 'competency_id' => $junior[1], 'level_term_id' => $term->id, 'rating_option_id' => $this->skillOption('Developing', 'Skill-4')]);
        SkillRating::factory()->create(['student_id' => $student->id, 'competency_id' => $junior[2], 'level_term_id' => $term->id, 'rating_option_id' => null]);

        $row = $this->props($this->open($this->teacher)->assertOk())['grid']['students'][0];

        $this->assertSame([], $row['cells']);
        $this->assertSame(2, $row['hidden_count']);
        $this->assertSame(3, SkillRating::count());
    }

    public function test_only_the_class_staff_and_leaders_may_open_a_class_and_the_list_shows_their_own(): void
    {
        $this->open($this->makeUser('subject_teacher', 'early_years'))->assertForbidden();
        $this->open($this->makeUser('homeroom_teacher', 'early_years'))->assertForbidden();
        $this->open($this->makeUser('head_of_primary', 'early_years'))->assertOk();
        $this->open($this->makeUser('admin'), $this->classOf('Year 3'))->assertForbidden();

        $own = $this->props($this->actingAs($this->teacher)->get('/assessment/skills'))['classes'];
        $this->assertSame([['id' => $this->class->id, 'name' => 'Nursery']], $own);
        $this->assertSame('no_selection', $this->props($this->actingAs($this->teacher)->get('/assessment/skills'))['grid']['state']);
    }

    public function test_a_teacher_with_no_class_gets_a_plain_note(): void
    {
        $props = $this->props($this->actingAs($this->makeUser('homeroom_teacher', 'early_years'))->get('/assessment/skills')->assertOk());

        $this->assertSame([], $props['classes']);
        $this->assertStringContainsString('homeroom or assistant', $props['classes_note']);
    }
}
