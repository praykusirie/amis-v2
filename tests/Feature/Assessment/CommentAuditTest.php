<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Modules\Assessment\Actions\ClearReportCommentsAction;
use App\Modules\Assessment\Actions\ClearSubjectCommentsAction;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CommentsWorld;
use Tests\TestCase;

class CommentAuditTest extends TestCase
{
    use CommentsWorld;
    use RefreshDatabase;

    private const SECRET = 'ZQX-private-detail-about-a-child';

    private SchoolClass $class;

    private User $teacher;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        $this->class = $this->classOf('Year 10');
        $this->teacher = $this->makeUser('homeroom_teacher', 'igcse');
        $this->makeHomeroom($this->teacher, $this->class);
        $this->student = $this->enrolStudent($this->class);
    }

    /** @return Collection<int, AuditEvent> */
    private function events(string $prefix)
    {
        return AuditEvent::where('action', 'like', $prefix.'%')->orderBy('id')->get();
    }

    public function test_create_update_and_clear_of_a_class_comment_are_audited_without_the_text(): void
    {
        $this->saveOverall($this->teacher, $this->class, $this->term, [$this->note($this->student, self::SECRET)]);
        $this->saveOverall($this->teacher, $this->class, $this->term, [$this->note($this->student, self::SECRET.' changed', 1)]);
        app(ClearReportCommentsAction::class)->execute([
            'level_term_id' => $this->term->id, 'class_id' => $this->class->id, 'cells' => [['student_id' => $this->student->id, 'version' => 2]],
        ], $this->teacher);

        $events = $this->events('report_comment.');
        $this->assertSame(['report_comment.created', 'report_comment.updated', 'report_comment.cleared'], $events->pluck('action')->all());
        foreach ($events as $event) {
            $this->assertStringNotContainsString('ZQX', json_encode($event->getAttributes()), $event->action);
            $this->assertSame($this->teacher->id, $event->actor_id);
        }
        $this->assertSame(strlen(self::SECRET), $events[0]->after_json['lengths']['class_teacher_notes']);
        $this->assertTrue($events[0]->after_json['filled']['class_teacher_notes']);
        $this->assertSame(1, $events[0]->after_json['version']);
        $this->assertSame(2, $events[1]->after_json['version']);
        $this->assertSame(1, $events[1]->before_json['version']);
        $this->assertSame(2, $events[2]->before_json['version']);
        $this->assertNull($events[2]->after_json);
    }

    public function test_subject_comments_are_audited_without_the_text(): void
    {
        $physics = $this->makeSubject('Physics', 'igcse');
        $this->assignTeacher($this->teacher, $this->class, $physics);
        $this->saveSubject($this->teacher, $this->class, $physics, $this->term, [$this->subjectNote($this->student, self::SECRET, 0, ['areas_for_improvement' => self::SECRET])]);
        app(ClearSubjectCommentsAction::class)->execute([
            'level_term_id' => $this->term->id, 'class_id' => $this->class->id, 'subject_id' => $physics->id, 'cells' => [['student_id' => $this->student->id, 'version' => 1]],
        ], $this->teacher);

        $events = $this->events('subject_comment.');
        $this->assertSame(['subject_comment.created', 'subject_comment.cleared'], $events->pluck('action')->all());
        foreach ($events as $event) {
            $this->assertStringNotContainsString('ZQX', json_encode($event->getAttributes()));
        }
        $this->assertSame($physics->id, $events[0]->after_json['subject_id']);
    }

    public function test_a_clear_that_finds_a_stale_version_writes_no_audit_row_and_keeps_the_comment(): void
    {
        $this->saveOverall($this->teacher, $this->class, $this->term, [$this->note($this->student)]);

        $out = app(ClearReportCommentsAction::class)->execute([
            'level_term_id' => $this->term->id, 'class_id' => $this->class->id, 'cells' => [['student_id' => $this->student->id, 'version' => 9]],
        ], $this->teacher);

        $this->assertSame('conflict', $out['cells'][0]['status']);
        $this->assertCount(0, $this->events('report_comment.cleared'));
    }
}
