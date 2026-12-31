<?php

namespace Tests\Feature\Dashboard;

use App\Models\User;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Support\TeacherDashboard;
use App\Modules\Reporting\Models\ReportCard;
use App\Modules\Reporting\Models\ReportCardTerm;
use App\Modules\Reporting\Models\ReportTemplate;
use Database\Seeders\ReportingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Role;
use Tests\Support\AttendanceWorld;
use Tests\Support\CommentsWorld;
use Tests\TestCase;

/** The teacher dashboard shows the same numbers the grids show, only for the teacher's own classes and subjects, on a fake school. */
class TeacherDashboardTest extends TestCase
{
    use AttendanceWorld;
    use CommentsWorld;
    use RefreshDatabase;

    private Subject $physics;

    private Subject $music;

    private Subject $maths;

    protected function setUp(): void
    {
        parent::setUp();
        $this->attendanceSetUp();
        $this->seed(ReportingSeeder::class);
        $this->primaryTerm();
        $this->physics = $this->makeSubject('Physics');
        $this->music = Subject::where('name', 'Music')->firstOrFail();
        $this->maths = $this->makeSubject('Mathematics', 'primary');
    }

    /** @return array<string, mixed> */
    private function dash(User $user): array
    {
        $this->actingAs($user);

        return app(TeacherDashboard::class)->for($user);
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

    /** @return array{filled: int, expected: int} what the marks page itself shows for one class and subject */
    private function marksGrid(User $user, SchoolClass $class, Subject $subject): array
    {
        $grid = $this->props($this->actingAs($user)->get('/assessment/marks?'.http_build_query(['class_id' => $class->id, 'subject_id' => $subject->id])))['grid'];
        $filled = 0;
        foreach ($grid['students'] as $s) {
            foreach ((array) $s['cells'] as $cell) {
                $filled += $cell['value'] !== null ? 1 : 0;
            }
        }

        return ['filled' => $filled, 'expected' => count($grid['students']) * count($grid['columns'])];
    }

    /** @return array<string, mixed>|null */
    private function row(array $dash, SchoolClass $class): ?array
    {
        return collect($dash['classes'])->firstWhere('id', $class->id);
    }

    // ── The numbers are the grids' numbers ────────────────────────────────────

    public function test_marks_to_enter_equal_what_the_marks_page_shows(): void
    {
        $teacher = $this->makeUser('subject_teacher', 'igcse');
        $this->assignTeacher($teacher, $this->y10, $this->physics);
        $students = [$this->enrolStudent($this->y10), $this->enrolStudent($this->y10), $this->enrolStudent($this->y10)];
        $this->postMarks($teacher, $this->y10, $this->physics, [$this->cellFor($students[0], 'cl1', 70), $this->cellFor($students[1], 'cl1', 55)])->assertOk();

        $grid = $this->marksGrid($teacher, $this->y10, $this->physics);
        $row = $this->row($this->dash($teacher), $this->y10);

        $this->assertSame($grid, $row['marks']);
        $this->assertGreaterThan(0, $grid['filled']);
        $this->assertSame($grid['expected'] - $grid['filled'], $this->dash($teacher)['totals']['marks']);
        $this->assertSame(['entered' => $grid['filled'], 'expected' => $grid['expected']], $this->dash($teacher)['progress']);
    }

    public function test_cpa_ratings_missing_equal_what_the_cpa_page_shows(): void
    {
        $class = $this->y3;
        $teacher = $this->makeUser('subject_teacher', 'primary');
        $this->assignTeacher($teacher, $class, $this->music);
        $one = $this->enrolStudent($class);
        $this->enrolStudent($class);
        $criteria = $this->criteriaOf('Music');
        $this->postRatings($teacher, $class, $this->music, [$this->ratingCell($one, $criteria[0], $this->cpaOption('Proficient'))])->assertOk();

        $props = $this->props($this->actingAs($teacher)->get('/assessment/cpa?'.http_build_query(['class_id' => $class->id, 'subject_id' => $this->music->id])));
        $filled = 0;
        foreach ($props['grid']['students'] as $s) {
            $filled += collect($s['cells'])->filter(fn ($c) => $c['option_id'] !== null)->count();
        }
        $expected = count($props['grid']['students']) * count($props['grid']['columns']);

        $row = $this->row($this->dash($teacher), $class);
        $this->assertSame(['filled' => $filled, 'expected' => $expected], $row['ratings']);
        $this->assertSame($expected - $filled, $this->dash($teacher)['totals']['ratings']);
        $this->assertSame(1, $filled);
    }

    public function test_skill_ratings_missing_equal_what_the_skills_page_shows(): void
    {
        $nursery = $this->classOf('Nursery', null);
        $teacher = $this->makeUser('homeroom_teacher', 'early_years');
        $this->makeHomeroom($teacher, $nursery);
        $student = $this->enrolStudent($nursery);
        $competencies = $this->skillCompetencyIds('Skill-3');
        $this->postSkills($teacher, $nursery, [$this->skillCell($student, $competencies[0], $this->skillOption('Secure', 'Skill-3'))])->assertOk();

        $props = $this->props($this->actingAs($teacher)->get('/assessment/skills?class_id='.$nursery->id));
        $shown = collect($props['grid']['categories'])->flatMap(fn ($c) => collect($c['competencies'])->pluck('id'))->count();
        $row = $this->row($this->dash($teacher), $nursery);

        $this->assertSame(['filled' => 1, 'expected' => $shown], $row['ratings']);
    }

    public function test_class_comments_to_write_follow_the_comment_page(): void
    {
        $teacher = $this->homeroomOf($this->y4);
        $first = $this->enrolStudent($this->y4);
        $this->enrolStudent($this->y4);
        $this->saveOverall($teacher, $this->y4, $this->primaryTerm(), [$this->note($first, 'A steady term with good effort overall, well done.')]);

        $dash = $this->dash($teacher);

        $this->assertSame(1, $this->row($dash, $this->y4)['comments']['filled']);
        $this->assertSame(2, $this->row($dash, $this->y4)['comments']['expected']);
        $this->assertSame(1, $dash['totals']['comments']);
        $this->assertContains('Class comments', array_column($dash['actions'], 'label'));
    }

    // ── Only their own work ───────────────────────────────────────────────────

    public function test_a_subject_teacher_sees_only_their_class_and_subject(): void
    {
        $teacher = $this->makeUser('subject_teacher', 'igcse');
        $this->assignTeacher($teacher, $this->y10, $this->physics);
        $this->enrolStudent($this->y10);
        $other = $this->classOf('Year 11');
        $this->enrolStudent($other);
        $this->assignTeacher($this->makeUser('subject_teacher', 'igcse'), $other, $this->physics);

        $dash = $this->dash($teacher);

        $this->assertSame([$this->y10->id], array_column($dash['classes'], 'id'));
        $this->assertSame(1, $dash['totals']['students']);
        $this->assertSame(['Physics'], $this->row($dash, $this->y10)['roles']);
        $this->assertNull($this->row($dash, $this->y10)['register']);
        $this->assertSame(['marks', 'subject-comments'], array_column($dash['actions'], 'key'));
        $this->assertSame([], array_values(array_filter($dash['todo'], fn ($t) => str_contains($t['key'], "-{$other->id}"))));
    }

    public function test_a_secondary_homeroom_teacher_without_a_subject_has_no_marks_work(): void
    {
        $teacher = $this->homeroomOf($this->y10, 'homeroom_teacher', 'igcse');
        $this->enrolStudent($this->y10);

        $row = $this->row($this->dash($teacher), $this->y10);

        $this->assertNull($row['marks']);
        $this->assertSame(['Homeroom'], $row['roles']);
        $this->assertSame(0, $this->dash($teacher)['totals']['marks']);
    }

    public function test_an_assistant_gets_the_register_and_class_comments_but_no_marks(): void
    {
        $teacher = $this->homeroomOf($this->y4, 'assistant_teacher');
        $this->enrolStudent($this->y4);

        $dash = $this->dash($teacher);
        $row = $this->row($dash, $this->y4);

        $this->assertSame(['Assistant'], $row['roles']);
        $this->assertNull($row['marks']);
        $this->assertSame(['filled' => 0, 'expected' => 1], $row['comments']);
        $this->assertSame(1, $dash['totals']['registers']);
    }

    public function test_a_homeroom_teacher_gets_the_register_only_for_their_own_class(): void
    {
        $teacher = $this->homeroomOf($this->y4);
        $this->enrolStudent($this->y4);
        $this->enrolStudent($this->y3);
        $this->assignTeacher($teacher, $this->y3, $this->maths);

        $dash = $this->dash($teacher);

        $this->assertSame('to_record', $this->row($dash, $this->y4)['register']);
        $this->assertNull($this->row($dash, $this->y3)['register']);
        $this->assertSame(1, $dash['totals']['registers']);
    }

    public function test_the_register_to_record_clears_once_it_is_saved(): void
    {
        $teacher = $this->homeroomOf($this->y4);
        $student = $this->enrolStudent($this->y4);

        $this->assertSame('to_record', $this->row($this->dash($teacher), $this->y4)['register']);
        $this->saveRegister($teacher, $this->y4, [$this->rowFor($student)])->assertOk();

        $dash = $this->dash($teacher);
        $this->assertSame('recorded', $this->row($dash, $this->y4)['register']);
        $this->assertSame(0, $dash['totals']['registers']);
    }

    public function test_a_primary_teacher_never_gets_a_subject_comments_count(): void
    {
        $teacher = $this->homeroomOf($this->y4);
        $this->assignTeacher($teacher, $this->y4, $this->maths);
        $this->enrolStudent($this->y4);

        $dash = $this->dash($teacher);

        $this->assertSame([], array_values(array_filter($dash['todo'], fn ($t) => str_starts_with($t['key'], 'subject-comments'))));
    }

    public function test_a_secondary_subject_teacher_counts_subject_comments_they_may_write(): void
    {
        $teacher = $this->makeUser('subject_teacher', 'igcse');
        $this->assignTeacher($teacher, $this->y10, $this->physics);
        $first = $this->enrolStudent($this->y10);
        $this->enrolStudent($this->y10);
        $this->saveSubject($teacher, $this->y10, $this->physics, $this->term, [$this->subjectNote($first)]);

        $row = $this->row($this->dash($teacher), $this->y10);

        $this->assertSame(['filled' => 1, 'expected' => 2], $row['comments']);
    }

    public function test_a_locked_pupil_is_not_counted_as_work(): void
    {
        $class = $this->y3;
        $teacher = $this->makeUser('subject_teacher', 'primary');
        $this->assignTeacher($teacher, $class, $this->music);
        $kept = $this->enrolStudent($class);
        $locked = $this->enrolStudent($class);
        $columns = count($this->criteriaOf('Music'));
        $this->lockCard($class, $locked);

        $row = $this->row($this->dash($teacher), $class);

        $this->assertSame(['filled' => 0, 'expected' => $columns], $row['ratings']);
        $this->assertNotNull($kept);
    }

    public function test_a_teacher_with_nothing_assigned_gets_an_empty_dashboard(): void
    {
        $teacher = $this->makeUser('subject_teacher', 'igcse');

        $dash = $this->dash($teacher);

        $this->assertSame([], $dash['classes']);
        $this->assertSame([], $dash['todo']);
        $this->assertNull($dash['progress']);
        $this->assertSame(0, $dash['totals']['students']);
    }

    // ── Who gets which dashboard ──────────────────────────────────────────────

    public function test_the_page_serves_the_teacher_block_only_to_teachers_and_leaders_get_their_own(): void
    {
        $teacher = $this->makeUser('subject_teacher', 'igcse');
        $this->assignTeacher($teacher, $this->y10, $this->physics);

        $this->actingAs($teacher)->get('/dashboard')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('kind', 'teacher')->missing('attendance_cards'));

        foreach (['admin', 'head_of_secondary', 'deputy_upper_secondary'] as $role) {
            $this->actingAs($this->makeUser($role, 'igcse'))->get('/dashboard')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('kind', 'leader')->missing('teacher'));
        }
    }

    public function test_office_roles_get_the_plain_dashboard(): void
    {
        foreach (['accountant', 'print_coordinator'] as $role) {
            if (! Role::where('name', $role)->exists()) {
                continue;
            }
            $this->actingAs($this->makeUser($role))->get('/dashboard')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('kind', 'plain')->missing('teacher')
                // Only the print coordinator has print cards; the accountant has no exam access.
                ->loadDeferredProps(fn (AssertableInertia $d) => $d->has('print_cards', $role === 'print_coordinator' ? 2 : 0)));
        }
    }

    public function test_a_saved_mark_changes_the_count_on_the_next_load(): void
    {
        $teacher = $this->makeUser('subject_teacher', 'igcse');
        $this->assignTeacher($teacher, $this->y10, $this->physics);
        $student = $this->enrolStudent($this->y10);
        $before = $this->dash($teacher)['totals']['marks'];

        $this->postMarks($teacher, $this->y10, $this->physics, [$this->cellFor($student, 'cl1', 60)])->assertOk();

        $this->assertSame($before - 1, $this->dash($teacher)['totals']['marks']);
    }

    public function test_the_number_of_queries_does_not_grow_with_the_number_of_students(): void
    {
        $teacher = $this->makeUser('subject_teacher', 'igcse');
        $this->assignTeacher($teacher, $this->y10, $this->physics);
        $this->enrolStudent($this->y10);
        $this->dash($teacher);
        DB::enableQueryLog();
        $this->dash($teacher);
        $small = count(DB::getQueryLog());

        foreach (range(1, 12) as $i) {
            $this->enrolStudent($this->y10);
        }
        DB::flushQueryLog();
        $this->dash($teacher);
        $large = count(DB::getQueryLog());

        $this->assertSame($small, $large);
    }

    private function lockCard(SchoolClass $class, Student $student): void
    {
        $term = $this->primaryTerm();
        ReportCardTerm::updateOrCreate(['level_term_id' => $term->id, 'section_id' => Section::where('code', 'primary')->value('id')], ['mode' => 'open']);
        ReportCard::factory()->approved()->create(['template_id' => ReportTemplate::where('key', 'primary_y3_6')->value('id'), 'student_id' => $student->id, 'level_term_id' => $term->id, 'version' => 1]);
    }
}
