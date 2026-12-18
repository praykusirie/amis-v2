<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Assessment\Models\NumericScore;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Subject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Support\MarksWorld;
use Tests\TestCase;

class ClearMarksTest extends TestCase
{
    use MarksWorld;
    use RefreshDatabase;

    private SchoolClass $class;

    private Subject $subject;

    private User $teacher;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        $this->class = $this->classOf('Year 10');
        $this->subject = $this->makeSubject();
        $this->teacher = $this->makeUser('subject_teacher', 'igcse');
        $this->assignTeacher($this->teacher, $this->class, $this->subject);
        $this->student = $this->enrolStudent($this->class);
        $cells = [];
        foreach (['cl1' => 80, 'cl2' => 80, 'cl3' => 80, 'midterm' => 60, 'endterm' => 70] as $key => $value) {
            $cells[] = $this->cellFor($this->student, $key, $value);
        }
        $this->postMarks($this->teacher, $this->class, $this->subject, $cells)->assertOk();
    }

    private function clear(array $cells, ?User $actor = null, $term = null)
    {
        return $this->postMarks($actor ?? $this->teacher, $this->class, $this->subject, $cells, $term, 'marks/clear');
    }

    private function score(string $key): NumericScore
    {
        return $this->storedScore($this->student, $this->subject, $key);
    }

    private function target(string $key, int $version = 1): array
    {
        return ['student_id' => $this->student->id, 'component_id' => $this->componentId($key), 'version' => $version];
    }

    public function test_one_mark_is_cleared_to_not_entered_never_to_zero_and_the_result_follows(): void
    {
        $this->clear([$this->target('endterm')])->assertOk()
            ->assertJsonPath('cells.0.status', 'cleared')->assertJsonPath('cells.0.version', 2)
            ->assertJsonPath('rows.0.final', 35)->assertJsonPath('rows.0.parts.endterm', 0);

        $score = $this->score('endterm');
        $this->assertSame(['not_entered', null, 2, $this->teacher->id], [$score->status, $score->value, $score->version, $score->entered_by]);
        $this->assertSame(80, (int) $this->score('cl1')->value);
    }

    public function test_the_old_value_is_kept_in_the_audit_log(): void
    {
        $this->clear([$this->target('endterm')])->assertOk();

        $event = AuditEvent::where('action', 'numeric_score.cleared')->firstOrFail();
        $this->assertSame([70, 'entered', 1], [(int) $event->before_json['value'], $event->before_json['status'], $event->before_json['version']]);
        $this->assertSame([null, 'not_entered', 2], [$event->after_json['value'], $event->after_json['status'], $event->after_json['version']]);
        $this->assertSame($this->teacher->id, $event->actor_id);
    }

    public function test_the_whole_grid_clears_in_one_request(): void
    {
        $cells = array_map(fn (string $key) => $this->target($key), ['cl1', 'cl2', 'cl3', 'midterm', 'endterm']);

        $this->clear($cells)->assertOk()->assertJsonPath('rows.0.final', null);

        $this->assertSame(0, NumericScore::where('status', 'entered')->count());
        $this->assertSame(5, AuditEvent::where('action', 'numeric_score.cleared')->count());
        $this->assertNotNull(LevelTermScheme::firstOrFail()->locked_at);
    }

    public function test_a_stale_version_clears_nothing_and_shows_the_current_marks(): void
    {
        $other = $this->makeUser('subject_teacher', 'igcse');
        $this->assignTeacher($other, $this->class, $this->subject);
        $this->postMarks($other, $this->class, $this->subject, [$this->cellFor($this->student, 'cl2', 90, 1)])->assertOk();

        $this->clear([$this->target('cl1'), $this->target('cl2')])->assertStatus(409)
            ->assertJsonPath('code', 'conflict')->assertJsonPath('cells.0.value', 90)
            ->assertJsonPath('cells.0.version', 2)->assertJsonPath('cells.0.by', $other->name);
        $this->assertSame(0, NumericScore::where('status', 'not_entered')->count());
        $this->assertSame(0, AuditEvent::where('action', 'numeric_score.cleared')->count());
    }

    public function test_a_cleared_mark_can_be_entered_again_with_its_version(): void
    {
        $this->clear([$this->target('cl1')])->assertOk();

        $this->postMarks($this->teacher, $this->class, $this->subject, [$this->cellFor($this->student, 'cl1', 75, 2)])->assertOk()
            ->assertJsonPath('cells.0.status', 'saved')->assertJsonPath('cells.0.version', 3);
        $this->assertSame('entered', $this->score('cl1')->status);
    }

    public function test_clearing_something_already_clear_changes_nothing(): void
    {
        $this->clear([$this->target('cl1')])->assertOk();
        $before = AuditEvent::count();

        $this->clear([$this->target('cl1', 2)])->assertOk()->assertJsonPath('cells.0.version', 2);

        $this->assertSame($before, AuditEvent::count());
    }

    public function test_clearing_needs_the_same_window_and_the_same_access(): void
    {
        $stranger = $this->makeUser('subject_teacher', 'igcse');
        $this->clear([$this->target('cl1')], $stranger)->assertForbidden();
        $this->clear([$this->target('cl1')], $this->makeUser('deputy_lower_secondary', 'lower_secondary'))->assertForbidden();

        $this->term->update(['status' => 'closed']);
        $this->clear([$this->target('cl1')])->assertStatus(423)->assertJsonPath('code', 'locked');

        $this->term->update(['allow_edit' => true, 'unlock_until' => '2026-12-17 20:59:59']);
        Carbon::setTestNow('2026-12-17 20:59:59 UTC');
        $this->clear([$this->target('cl1')])->assertStatus(423);
        Carbon::setTestNow('2026-12-17 20:59:58 UTC');
        $this->clear([$this->target('cl1')])->assertOk();
    }

    public function test_a_student_who_left_the_class_is_not_cleared_by_the_old_teacher(): void
    {
        Enrollment::where('student_id', $this->student->id)->update(['status' => 'transferred']);

        $this->clear([$this->target('cl1')])->assertStatus(422);
        $this->assertSame('entered', $this->score('cl1')->status);
    }

    public function test_a_cell_that_was_never_filled_is_skipped(): void
    {
        $empty = $this->enrolStudent($this->class);

        $this->clear([['student_id' => $empty->id, 'component_id' => $this->componentId('cl1'), 'version' => 0]])->assertOk()
            ->assertJsonPath('cells.0.status', 'cleared')->assertJsonPath('cells.0.version', 0);
        $this->assertSame(5, NumericScore::count());
    }
}
