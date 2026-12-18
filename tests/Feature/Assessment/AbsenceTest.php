<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Assessment\Models\NumericScore;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\StudentSubject;
use App\Modules\Core\Models\Subject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MarksWorld;
use Tests\TestCase;

class AbsenceTest extends TestCase
{
    use MarksWorld;
    use RefreshDatabase;

    private const SUBJECTS = ['Mathematics', 'English', 'Science', 'French', 'Computing', 'Global Perspectives', 'Swahili'];

    private SchoolClass $class;

    private Subject $maths;

    private User $homeroom;

    private User $teacher;

    private Student $student;

    private LevelTerm $primary;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        $this->primary = $this->primaryTerm('midterm');
        $this->class = $this->classOf('Year 3');
        $this->maths = $this->makeSubject('Mathematics', 'primary');
        $this->homeroom = $this->makeUser('homeroom_teacher', 'primary');
        $this->makeHomeroom($this->homeroom, $this->class);
        $this->teacher = $this->makeUser('subject_teacher', 'primary');
        $this->assignTeacher($this->teacher, $this->class, $this->maths);
        $this->student = $this->enrolStudent($this->class);
    }

    private function absence(string $key, bool $absent, ?User $actor = null, ?Student $student = null, ?SchoolClass $class = null, ?LevelTerm $term = null)
    {
        return $this->actingAs($actor ?? $this->homeroom)->postJson('/assessment/marks/absence', [
            'level_term_id' => ($term ?? $this->primary)->id, 'class_id' => ($class ?? $this->class)->id, 'subject_id' => $this->maths->id,
            'student_id' => ($student ?? $this->student)->id, 'component_id' => $this->componentId($key, 'Primary Numeric'), 'absent' => $absent,
        ]);
    }

    private function enter(string $key, int|string $value, int $version = 0, ?User $actor = null, ?Subject $subject = null)
    {
        return $this->postMarks($actor ?? $this->teacher, $this->class, $subject ?? $this->maths,
            [$this->cellFor($this->student, $key, $value, $version, 'Primary Numeric')], $this->primary);
    }

    private function cellOf(string $key, ?Subject $subject = null): ?NumericScore
    {
        return $this->storedScore($this->student, $subject ?? $this->maths, $key, $this->primary, 'Primary Numeric');
    }

    private function absentCount(): int
    {
        return NumericScore::where('status', 'absent')->count();
    }

    public function test_absence_covers_every_report_subject_of_the_class(): void
    {
        $this->absence('midterm', true)->assertOk()->assertJsonPath('cells.0.status', 'absent');
        $this->assertSame(1, (int) $this->cellOf('midterm')->version);

        $this->assertSame(7, $this->absentCount());
        $this->assertSame(self::SUBJECTS, Subject::whereIn('id', NumericScore::pluck('subject_id'))->pluck('name')->sortBy(fn ($n) => array_search($n, self::SUBJECTS))->values()->all());
        $this->assertSame($this->homeroom->id, $this->cellOf('midterm')->entered_by);
    }

    public function test_a_homeroom_teacher_cannot_read_another_teachers_marks_through_the_subject_field(): void
    {
        $this->enter('midterm', 80)->assertOk();

        $response = $this->absence('midterm', false)->assertOk();

        $response->assertJsonPath('cells.0.status', 'present')->assertJsonMissingPath('cells.0.value')->assertJsonPath('rows', []);
        $this->assertStringNotContainsString($this->teacher->name, $response->getContent());
    }

    public function test_an_optional_subject_taken_in_another_year_is_not_marked_absent(): void
    {
        $optional = $this->makeSubject('French', 'primary');
        $optional->update(['is_optional' => true]);
        StudentSubject::create(['student_id' => $this->student->id, 'subject_id' => $optional->id, 'class_id' => $this->class->id, 'academic_year_id' => AcademicYear::factory()->create()->id]);

        $this->absence('midterm', true)->assertOk();

        $this->assertFalse(NumericScore::where('subject_id', $optional->id)->exists());
    }

    public function test_an_absent_period_is_left_out_of_the_mean_and_is_not_a_zero(): void
    {
        $this->primary->update(['current_assessment' => 'endterm']);
        $this->enter('monthly', 60)->assertOk();
        $this->absence('midterm', true, $this->makeUser('head_of_primary', 'primary'))->assertOk()->assertJsonPath('rows.0.final', 60);

        $this->enter('endterm', 70)->assertOk()->assertJsonPath('rows.0.final', 65)->assertJsonPath('rows.0.grade', 'C');
    }

    public function test_absence_never_touches_a_typed_mark_and_removing_it_clears_only_absent_cells(): void
    {
        $this->enter('midterm', 80)->assertOk();

        $leader = $this->makeUser('head_of_primary', 'primary');
        $this->absence('midterm', true, $leader)->assertOk()->assertJsonPath('cells.0.status', 'entered')->assertJsonPath('cells.0.value', 80);
        $this->assertSame('entered', $this->cellOf('midterm')->status);
        $this->assertSame(6, $this->absentCount());

        $this->absence('midterm', false, $leader)->assertOk()->assertJsonPath('cells.0.value', 80);
        $this->assertSame(0, $this->absentCount());
        $this->assertSame(80, (int) $this->cellOf('midterm')->value);
        $this->assertSame('not_entered', $this->cellOf('midterm', $this->makeSubject('English', 'primary'))->status);
    }

    public function test_a_typed_score_replaces_the_absence_and_zero_blank_and_absent_stay_distinct(): void
    {
        $this->absence('midterm', true)->assertOk();

        $this->enter('midterm', '', 1)->assertOk()->assertJsonPath('cells.0.status', 'rejected');
        $this->assertSame('absent', $this->cellOf('midterm')->status);

        $this->enter('midterm', 0, 1)->assertOk()->assertJsonPath('cells.0.status', 'saved')->assertJsonPath('cells.0.value', 0)->assertJsonPath('cells.0.version', 2);
        $score = $this->cellOf('midterm');
        $this->assertSame(['entered', 0], [$score->status, (int) $score->value]);
    }

    public function test_a_second_teacher_typing_over_a_changed_absence_gets_a_conflict(): void
    {
        $this->absence('midterm', true)->assertOk();
        $this->absence('midterm', false)->assertOk();

        $this->enter('midterm', 70, 1)->assertOk()->assertJsonPath('cells.0.status', 'conflict');
        $this->enter('midterm', 70, 2)->assertOk()->assertJsonPath('cells.0.status', 'saved');
    }

    public function test_marking_absence_twice_changes_nothing_the_second_time(): void
    {
        $this->absence('midterm', true)->assertOk();
        $audits = AuditEvent::count();

        $this->absence('midterm', true)->assertOk();
        $this->assertSame(1, (int) $this->cellOf('midterm')->version);

        $this->assertSame($audits, AuditEvent::count());
        $this->assertSame(7, $this->absentCount());
    }

    public function test_absence_is_audited_per_cell_and_locks_the_numeric_link(): void
    {
        $this->absence('midterm', true)->assertOk();

        $this->assertSame(7, AuditEvent::where('action', 'numeric_score.absence_set')->count());
        $this->assertNotNull(LevelTermScheme::where('entry_kind', 'numeric')->where('year_group_id', $this->class->year_group_id)->firstOrFail()->locked_at);
        $this->assertSame(1, AuditEvent::where('action', 'assessment.term_link_locked')->count());

        $this->absence('midterm', false)->assertOk();
        $this->assertSame(7, AuditEvent::where('action', 'numeric_score.absence_removed')->count());
    }

    public function test_who_may_mark_absence(): void
    {
        $assistant = $this->makeUser('assistant_teacher', 'primary');
        $this->makeHomeroom($assistant, $this->class, 'assistant');
        foreach ([$assistant, $this->makeUser('head_of_primary', 'primary'), $this->makeUser('admin')] as $allowed) {
            $this->absence('midterm', true, $allowed)->assertOk();
        }

        $otherHomeroom = $this->makeUser('homeroom_teacher', 'primary');
        $this->makeHomeroom($otherHomeroom, $this->classOf('Year 3', 'B'));
        foreach ([$this->teacher, $otherHomeroom, $this->makeUser('head_of_secondary', 'igcse'), User::factory()->create()] as $refused) {
            $this->absence('midterm', false, $refused)->assertForbidden();
        }
    }

    public function test_the_period_window_applies_and_leaders_pass_it(): void
    {
        $this->primary->update(['current_assessment' => 'monthly']);

        $this->absence('midterm', true)->assertStatus(423)->assertJsonPath('code', 'locked');
        $this->assertSame(0, NumericScore::count());
        $this->absence('midterm', true, $this->makeUser('head_of_primary', 'primary'))->assertOk();

        $this->primary->update(['status' => 'closed']);
        $this->absence('midterm', false)->assertStatus(423);
    }

    public function test_only_students_of_the_class_this_year_and_report_subjects_count(): void
    {
        $other = $this->enrolStudent($this->classOf('Year 3', 'B'));
        $left = $this->enrolStudent($this->class, 'left');

        $this->absence('midterm', true, null, $other)->assertStatus(422);
        $this->absence('midterm', true, null, $left)->assertStatus(422);
        $this->assertSame(0, NumericScore::count());

        $this->actingAs($this->makeUser('head_of_primary', 'primary'))->postJson('/assessment/marks/absence', [
            'level_term_id' => $this->primary->id, 'class_id' => $this->class->id, 'subject_id' => $this->makeSubject('Drama', 'primary')->id,
            'student_id' => $this->student->id, 'component_id' => $this->componentId('midterm', 'Primary Numeric'), 'absent' => true,
        ])->assertStatus(422);
    }

    public function test_a_moved_student_is_marked_by_the_new_homeroom_only(): void
    {
        $classB = $this->classOf('Year 3', 'B');
        $newHomeroom = $this->makeUser('homeroom_teacher', 'primary');
        $this->makeHomeroom($newHomeroom, $classB);
        Enrollment::where('student_id', $this->student->id)->update(['status' => 'transferred']);
        Enrollment::factory()->create(['student_id' => $this->student->id, 'class_id' => $classB->id, 'academic_year_id' => $this->year->id]);

        $this->absence('midterm', true)->assertStatus(422);
        $this->absence('midterm', true, $newHomeroom, null, $classB)->assertOk();
    }

    public function test_clearing_one_absent_cell_returns_it_to_not_entered(): void
    {
        $this->absence('midterm', true)->assertOk();

        $this->postMarks($this->teacher, $this->class, $this->maths, [['student_id' => $this->student->id, 'component_id' => $this->componentId('midterm', 'Primary Numeric'), 'version' => 1]], $this->primary, 'marks/clear')
            ->assertOk()->assertJsonPath('cells.0.status', 'cleared');
        $this->assertSame('not_entered', $this->cellOf('midterm')->status);
        $this->assertSame(6, $this->absentCount());
    }

    public function test_malformed_requests_are_refused(): void
    {
        $base = ['level_term_id' => $this->primary->id, 'class_id' => $this->class->id, 'subject_id' => $this->maths->id, 'student_id' => $this->student->id];

        $this->actingAs($this->homeroom)->postJson('/assessment/marks/absence', $base)->assertStatus(422);
        $this->actingAs($this->homeroom)->postJson('/assessment/marks/absence', $base + ['component_id' => $this->componentId('midterm', 'Primary Numeric'), 'absent' => 'maybe'])->assertStatus(422);
        $this->actingAs($this->homeroom)->postJson('/assessment/marks/absence', $base + ['component_id' => $this->componentId('cl1'), 'absent' => true])->assertStatus(422);
        $this->assertSame(0, NumericScore::count());
    }
}
