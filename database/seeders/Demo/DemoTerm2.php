<?php

namespace Database\Seeders\Demo;

use App\Models\User;
use App\Modules\Assessment\Actions\SaveMarksAction;
use App\Modules\Assessment\Actions\SetAbsenceAction;
use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Assessment\Models\SchemeComponent;
use App\Modules\Assessment\Support\EntryKinds;
use App\Modules\Assessment\Support\MarkRoster;
use App\Modules\Core\Actions\ApproveLeaveRequestAction;
use App\Modules\Core\Actions\MoveStudentAction;
use App\Modules\Core\Actions\RejectLeaveRequestAction;
use App\Modules\Core\Actions\SetAssessmentPeriodAction;
use App\Modules\Core\Actions\SubmitLeaveRequestAction;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Student;
use App\Modules\Reporting\Actions\SetReportCardTermAction;
use RuntimeException;

/** Term 2, open for work: some classes complete, some part done, most empty; report cards closed. */
final class DemoTerm2
{
    public function __construct(private DemoContext $c, private DemoRecords $records) {}

    public function run(): void
    {
        // The term switch swallows a failed scheme link, so ask.
        if (LevelTermScheme::whereIn('level_term_id', [$this->c->levelTerm(2, 'primary')->id, $this->c->levelTerm(2, 'secondary')->id])->doesntExist()) {
            throw new RuntimeException('Term 2 has no scheme links.');
        }
        $this->movements();
        app(SetAssessmentPeriodAction::class)->execute($this->c->levelTerm(2, 'primary'), 'midterm', $this->c->admin);

        // Complete classes: ready to close, release and approve.
        $head = $this->c->staff['head.primary'];
        $this->marks('Year 4A', $head);
        $this->marks('Year 1A', $head);
        $this->marks('Year 7A');
        $this->marks('Year 10A');

        // Part done.
        $this->marks('Year 5A', components: ['monthly'], skip: 5);
        $this->marks('Year 2A', components: ['monthly']);
        foreach (['Year 8A', 'Year 11A', 'Year 12'] as $class) {
            $this->marks($class, components: ['cl1']);
        }
        $this->absences('Year 2A');

        $this->records->classComments(2, ['Year 4A', 'Year 1A', 'Year 7A', 'Year 10A']);
        $this->records->subjectComments(2, ['Year 7A']);
        $this->records->cpa(2, ['Year 4A', 'Year 1A']);
        $this->records->skills(2, ['Nursery'], first: 10);

        foreach (Section::orderBy('sort_order')->get() as $section) {
            app(SetReportCardTermAction::class)->execute($this->c->admin, $this->c->levelTerm(2, EntryKinds::level($section->code)), $section, 'closed', 'Demo: not open for cards yet');
        }
    }

    /** A move between classes, a pupil who left, two requests waiting and one refused. */
    private function movements(): void
    {
        $pupil = fn (string $class, int $n): Student => Student::findOrFail($this->c->pupils($class)[$n]);
        app(MoveStudentAction::class)->execute($pupil('Year 7B', 1), $this->c->classes['Year 7A']->id, $this->c->admin);

        foreach ([['Year 5B', 1, 'approve'], ['Year 1A', 0, 'pending'], ['Year 8A', 0, 'pending'], ['Year 10A', 0, 'reject']] as [$class, $n, $outcome]) {
            $request = app(SubmitLeaveRequestAction::class)->execute($pupil($class, $n), ['leave_date' => '2026-12-18', 'reason' => 'Demo: the family is moving.'], $this->c->homeroom[$class]);
            if ($outcome === 'approve') {
                app(ApproveLeaveRequestAction::class)->execute($request, 'Demo: agreed.', $this->c->admin);
            } elseif ($outcome === 'reject') {
                app(RejectLeaveRequestAction::class)->execute($request, 'Demo: the family is staying.', $this->c->admin);
            }
        }
    }

    /**
     * @param  User|null  $actor  null: each subject's own teacher
     * @param  list<string>|null  $components  component keys to fill, null for all
     * @param  int  $skip  cells left empty on purpose
     */
    private function marks(string $name, ?User $actor = null, ?array $components = null, int $skip = 0): void
    {
        $class = $this->c->classes[$name];
        $levelTerm = $this->c->levelTerm(2, EntryKinds::level($this->c->section($name)));
        $link = LevelTermScheme::where(['level_term_id' => $levelTerm->id, 'year_group_id' => $class->year_group_id, 'entry_kind' => 'numeric'])->firstOrFail();
        $columns = SchemeComponent::where('scheme_version_id', $link->scheme_version_id)->orderBy('sort')->get()
            ->when($components !== null, fn ($all) => $all->whereIn('key', $components));
        // The roster as it is now: the move and the leaver have already happened.
        $here = $this->onRoll($name);

        foreach ($this->records->numericSubjects($name, $link->scheme_version_id) as $subject) {
            $takers = $subject->is_optional ? array_values(array_filter($here, fn (int $id) => isset($this->c->takes[$subject->id][$id]))) : $here;
            $cells = [];
            foreach ($takers as $studentId) {
                foreach ($columns as $component) {
                    if ($skip > 0) {
                        $skip--;

                        continue;
                    }
                    $cells[] = ['student_id' => $studentId, 'component_id' => $component->id, 'value' => DemoRecords::mark($studentId, $subject->id, $component->id), 'version' => 0];
                }
            }
            if ($cells === []) {
                continue;
            }
            $saved = app(SaveMarksAction::class)->execute(['level_term_id' => $levelTerm->id, 'class_id' => $class->id, 'subject_id' => $subject->id, 'cells' => $cells], $actor ?? $this->c->teaching[$name][$subject->id]);
            if (collect($saved['cells'])->contains(fn (array $c) => $c['status'] !== 'saved')) {
                throw new RuntimeException("Some Term 2 marks of {$name} were not saved.");
            }
        }
    }

    /** @return list<int> */
    private function onRoll(string $name): array
    {
        return MarkRoster::classStudentIds($this->c->classes[$name], $this->c->year->id);
    }

    private function absences(string $name): void
    {
        $class = $this->c->classes[$name];
        $levelTerm = $this->c->levelTerm(2, 'primary');
        $link = LevelTermScheme::where(['level_term_id' => $levelTerm->id, 'year_group_id' => $class->year_group_id, 'entry_kind' => 'numeric'])->firstOrFail();
        $midterm = SchemeComponent::where('scheme_version_id', $link->scheme_version_id)->where('key', 'midterm')->value('id');
        foreach (array_slice($this->onRoll($name), 0, 2) as $studentId) {
            app(SetAbsenceAction::class)->execute(['level_term_id' => $levelTerm->id, 'class_id' => $class->id, 'student_id' => $studentId, 'component_id' => $midterm, 'absent' => true], $this->c->admin);
        }
    }
}
