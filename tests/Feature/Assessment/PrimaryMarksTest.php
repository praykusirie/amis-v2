<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Assessment\Models\NumericScore;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Subject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Support\MarksWorld;
use Tests\TestCase;

class PrimaryMarksTest extends TestCase
{
    use MarksWorld;
    use RefreshDatabase;

    private SchoolClass $class;

    private Subject $maths;

    private User $teacher;

    private Student $student;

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
        $this->student = $this->enrolStudent($this->class);
    }

    private function cell(string $key, int|string|null $value, int $version = 0, ?Student $student = null): array
    {
        return $this->cellFor($student ?? $this->student, $key, $value, $version, 'Primary Numeric');
    }

    private function save(array $cells, ?User $actor = null, ?SchoolClass $class = null, ?Subject $subject = null, ?LevelTerm $term = null)
    {
        return $this->postMarks($actor ?? $this->teacher, $class ?? $this->class, $subject ?? $this->maths, $cells, $term ?? $this->primary);
    }

    private function stored(string $key): ?NumericScore
    {
        return $this->storedScore($this->student, $this->maths, $key, $this->primary, 'Primary Numeric');
    }

    public function test_a_primary_mark_is_saved_and_the_average_and_letter_come_back(): void
    {
        $this->save([$this->cell('monthly', 67)])->assertOk()
            ->assertJsonPath('cells.0.status', 'saved')->assertJsonPath('cells.0.version', 1)
            ->assertJsonPath('rows.0.final', 67)->assertJsonPath('rows.0.grade', 'C');
        $this->assertSame([$this->teacher->id, 'entered'], [$this->stored('monthly')->entered_by, $this->stored('monthly')->status]);
    }

    public function test_the_average_is_the_mean_of_the_periods_that_are_entered(): void
    {
        $this->primary->update(['current_assessment' => 'midterm']);

        $this->save([$this->cell('monthly', 70), $this->cell('midterm', 75)])->assertOk()
            ->assertJsonPath('rows.0.final', 72.5)->assertJsonPath('rows.0.grade', 'B');
    }

    public function test_marks_follow_the_same_rules_as_secondary(): void
    {
        foreach (['100.4', '101', '-1', 'ABS', ''] as $typed) {
            $this->save([$this->cell('monthly', $typed)])->assertOk()->assertJsonPath('cells.0.status', 'rejected');
        }
        $this->assertNull($this->stored('monthly'));

        $this->save([$this->cell('monthly', '99.5')])->assertOk()->assertJsonPath('cells.0.value', 100);
        $this->save([$this->cell('monthly', 0, 1)])->assertOk()->assertJsonPath('cells.0.value', 0)->assertJsonPath('rows.0.final', 0);
        $this->save([$this->cell('monthly', '', 2)])->assertOk()->assertJsonPath('cells.0.status', 'rejected');
        $this->assertSame('entered', $this->stored('monthly')->status);
    }

    public function test_a_period_that_is_not_open_is_locked_for_a_teacher_but_not_for_the_leaders(): void
    {
        $cells = [$this->cell('monthly', 60), $this->cell('midterm', 70)];

        $this->save($cells)->assertStatus(423)->assertJsonPath('code', 'locked');
        $this->assertSame(0, NumericScore::count());

        foreach (['admin', 'super_admin', 'head_of_primary'] as $role) {
            $leader = $this->makeUser($role, 'primary');
            $this->save([$this->cell('midterm', 70, $this->stored('midterm')?->version ?? 0)], $leader)->assertOk()->assertJsonPath('cells.0.status', 'saved');
        }
    }

    public function test_every_period_up_to_the_current_one_is_open(): void
    {
        $this->primary->update(['current_assessment' => 'endterm']);

        $this->save([$this->cell('monthly', 60), $this->cell('midterm', 70), $this->cell('endterm', 80)])->assertOk()
            ->assertJsonPath('rows.0.final', 70);
    }

    public function test_a_closed_primary_term_is_locked_and_an_edit_window_ends_on_the_exact_second(): void
    {
        $this->primary->update(['status' => 'closed', 'allow_edit' => true, 'unlock_until' => '2026-12-17 20:59:59']);

        Carbon::setTestNow('2026-12-17 20:59:58 UTC');
        $this->save([$this->cell('monthly', 60)])->assertOk();
        Carbon::setTestNow('2026-12-17 20:59:59 UTC');
        $this->save([$this->cell('monthly', 61, 1)])->assertStatus(423)->assertJsonPath('code', 'locked');
        $this->assertSame(60, (int) $this->stored('monthly')->value);
    }

    public function test_the_first_save_locks_the_numeric_link_of_the_year_group_with_one_audit_entry(): void
    {
        $this->save([$this->cell('monthly', 60)])->assertOk();
        $this->save([$this->cell('monthly', 61, 1)])->assertOk();

        $link = LevelTermScheme::where('year_group_id', $this->class->year_group_id)->where('entry_kind', 'numeric')->firstOrFail();
        $this->assertNotNull($link->locked_at);
        $this->assertSame(1, AuditEvent::where('action', 'assessment.term_link_locked')->count());
        $this->assertSame(1, AuditEvent::where('action', 'numeric_score.updated')->count());
    }

    public function test_a_second_teacher_on_the_same_cell_gets_a_conflict(): void
    {
        $other = $this->makeUser('subject_teacher', 'primary');
        $this->assignTeacher($other, $this->class, $this->maths);
        $this->save([$this->cell('monthly', 60)])->assertOk();

        $this->save([$this->cell('monthly', 90, 0)], $other)->assertOk()
            ->assertJsonPath('cells.0.status', 'conflict')->assertJsonPath('cells.0.value', 60)->assertJsonPath('cells.0.by', $this->teacher->name);
    }

    // ── what a primary save may point at ─────────────────────────────────────

    public function test_early_years_classes_and_mismatched_terms_are_refused_even_for_admins(): void
    {
        $admin = $this->makeUser('admin');
        $nursery = $this->classOf('Nursery', null);
        $play = $this->makeSubject('Play', 'early_years');
        $baby = $this->enrolStudent($nursery);

        $this->save([$this->cell('monthly', 50, 0, $baby)], $admin, $nursery, $play)->assertStatus(422);
        $this->save([$this->cell('monthly', 50)], $admin, null, null, $this->term)->assertStatus(422);
        $igcse = $this->classOf('Year 10');
        $physics = $this->makeSubject('Physics');
        $senior = $this->enrolStudent($igcse);
        $this->save([$this->cellFor($senior, 'cl1', 50)], $admin, $igcse, $physics, $this->primary)->assertStatus(422);
        $this->assertSame(0, NumericScore::count());
    }

    public function test_only_the_seven_report_subjects_take_marks(): void
    {
        $drama = $this->makeSubject('Drama', 'primary');
        $music = Subject::firstOrCreate(['section_id' => $drama->section_id, 'name' => 'Music'], ['subject_type' => 'CPA', 'is_optional' => false, 'is_active' => true]);
        foreach ([$drama, $music] as $subject) {
            $this->assignTeacher($this->teacher, $this->class, $subject);
            $this->save([$this->cell('monthly', 60)], null, null, $subject)->assertStatus(422)->assertJsonValidationErrors('subject_id');
        }
        $this->assertSame(0, NumericScore::count());
    }

    public function test_a_column_of_another_scheme_is_refused(): void
    {
        $this->save([$this->cell('monthly', 60), $this->cellFor($this->student, 'cl1', 50)])->assertStatus(422)->assertJsonValidationErrors('cells');
        $this->assertSame(0, NumericScore::count());
    }

    public function test_a_student_not_in_the_class_refuses_the_whole_save(): void
    {
        $other = $this->enrolStudent($this->classOf('Year 3', 'B'));

        $this->save([$this->cell('monthly', 60), $this->cell('monthly', 60, 0, $other)])->assertStatus(422)->assertJsonValidationErrors('cells');
        $this->assertSame(0, NumericScore::count());
    }

    public function test_a_student_moved_mid_term_keeps_the_marks_and_the_new_teacher_edits_them(): void
    {
        $this->save([$this->cell('monthly', 60)])->assertOk();
        $classB = $this->classOf('Year 3', 'B');
        $newTeacher = $this->makeUser('subject_teacher', 'primary');
        $this->assignTeacher($newTeacher, $classB, $this->maths);
        Enrollment::where('student_id', $this->student->id)->update(['status' => 'transferred']);
        Enrollment::factory()->create(['student_id' => $this->student->id, 'class_id' => $classB->id, 'academic_year_id' => $this->year->id]);

        $this->save([$this->cell('monthly', 61, 1)])->assertStatus(422);
        $this->save([$this->cell('monthly', 65, 1)], $newTeacher, $classB)->assertOk()->assertJsonPath('cells.0.version', 2);
        $this->assertSame(65, (int) $this->stored('monthly')->value);
    }

    // ── who ──────────────────────────────────────────────────────────────────

    public function test_nobody_else_may_save_primary_marks(): void
    {
        $cells = [$this->cell('monthly', 60)];
        $science = $this->makeSubject('Science', 'primary');
        $otherSubject = $this->makeUser('subject_teacher', 'primary');
        $this->assignTeacher($otherSubject, $this->class, $science);
        $homeroom = $this->makeUser('homeroom_teacher', 'primary');
        $this->makeHomeroom($homeroom, $this->class);
        $assistant = $this->makeUser('assistant_teacher', 'primary');
        $this->makeHomeroom($assistant, $this->class, 'assistant');

        foreach ([$otherSubject, $homeroom, $assistant, $this->makeUser('head_of_secondary', 'igcse'),
            $this->makeUser('deputy_lower_secondary', 'lower_secondary'), User::factory()->create()] as $outsider) {
            $this->save($cells, $outsider)->assertForbidden();
        }
        $this->assertSame(0, NumericScore::count());
    }
}
