<?php

namespace Database\Seeders\Demo;

use App\Modules\Assessment\Actions\Concerns\LocksTermLink;
use App\Modules\Assessment\Actions\CorrectResultAction;
use App\Modules\Assessment\Actions\ReleaseSectionResultsAction;
use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Assessment\Models\SchemeComponent;
use App\Modules\Assessment\Models\SchemeReportSubject;
use App\Modules\Assessment\Services\ResolveTermScheme;
use App\Modules\Assessment\Support\EntryKinds;
use App\Modules\Attendance\Actions\ClearRegisterAction;
use App\Modules\Attendance\Actions\StoreClosureAction;
use App\Modules\Attendance\Actions\SyncTermTotalsAction;
use App\Modules\Attendance\Support\SchoolDays;
use App\Modules\Core\Actions\SwitchCurrentTermAction;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Subject;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Term 1 as a closed, released archive: entered while it is current, then the term is switched and every section released
 * by the real job. Marks and registers are inserted in batches (too many for one action call each); snapshots are not.
 */
final class DemoTerm1
{
    use LocksTermLink;

    private const LAST_DAY = '2026-12-15';

    public function __construct(private DemoContext $c, private DemoRecords $records) {}

    public function run(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $this->marks();
        $this->records->cpa(1, array_keys($this->c->classes));
        $this->records->skills(1, array_keys($this->c->classes));
        $this->records->classComments(1, array_keys($this->c->classes));
        $this->records->subjectComments(1, array_keys($this->c->classes));

        Carbon::setTestNow('2026-12-15 15:00:00');
        $this->closures();
        $this->attendance();

        Carbon::setTestNow('2026-12-18 10:00:00');
        foreach (['primary', 'secondary'] as $level) {
            app(SwitchCurrentTermAction::class)->execute($this->c->levelTerm(2, $level), $this->c->admin);
        }
        $this->release();
        $this->correct();
    }

    private function marks(): void
    {
        $rows = [];
        $links = [];
        $cell = 0;
        $written = 0;
        $now = now();
        foreach ($this->c->classes as $name => $class) {
            $section = $this->c->section($name);
            if (! in_array('numeric', EntryKinds::for($section), true) || $this->c->pupils($name) === []) {
                continue;
            }
            $levelTerm = $this->c->levelTerm(1, EntryKinds::level($section));
            $link = $links[$class->year_group_id] ??= $this->lockedLink($levelTerm, $class);
            $components = SchemeComponent::where('scheme_version_id', $link->scheme_version_id)->orderBy('sort')->get();
            foreach ($this->records->numericSubjects($name, $link->scheme_version_id) as $subject) {
                $teacher = $this->c->teaching[$name][$subject->id];
                foreach ($this->c->takers($name, $subject) as $studentId) {
                    foreach ($components as $component) {
                        $absent = ++$cell % 730 === 0;
                        $rows[] = [
                            'student_id' => $studentId, 'subject_id' => $subject->id, 'level_term_id' => $levelTerm->id, 'scheme_component_id' => $component->id,
                            'value' => $absent ? null : DemoRecords::mark($studentId, $subject->id, $component->id),
                            'status' => $absent ? 'absent' : 'entered', 'version' => 1, 'entered_by' => $teacher->id, 'created_at' => $now, 'updated_at' => $now,
                        ];
                        if (count($rows) === 1000) {
                            $written += $this->insert('numeric_scores', $rows, 'demo.marks_imported');
                        }
                    }
                }
            }
        }
        $written += $this->insert('numeric_scores', $rows, 'demo.marks_imported');
    }

    /** The term's scheme for a year group, fixed as the first stored mark would fix it. */
    private function lockedLink(LevelTerm $levelTerm, SchoolClass $class): LevelTermScheme
    {
        $link = app(ResolveTermScheme::class)->resolve($levelTerm, $class->yearGroup, 'numeric', $this->c->admin->id);
        $this->lockLink($link, $this->c->admin);

        return $link;
    }

    /** @param  list<array<string, mixed>>  $rows  emptied once written, with one audit event per batch */
    private function insert(string $table, array &$rows, string $action): int
    {
        $count = count($rows);
        if ($count > 0) {
            DB::table($table)->insert($rows);
            $this->c->audit($action, $table, ['count' => $count]);
            $rows = [];
        }

        return $count;
    }

    private function closures(): void
    {
        foreach ([
            ['2026-10-12', '2026-10-16', 'Mid-term break'],
            ['2026-12-09', '2026-12-09', 'Independence Day'],
            ['2026-12-24', '2026-12-25', 'Christmas'],
            ['2027-01-12', '2027-01-12', 'Zanzibar Revolution Day'],
        ] as [$from, $to, $reason]) {
            app(StoreClosureAction::class)->execute(['start_date' => $from, 'end_date' => $to, 'reason' => $reason], $this->c->admin);
        }
    }

    private function attendance(): void
    {
        $term = $this->c->term(1);
        $days = array_column(SchoolDays::between($this->c->school->term1From, self::LAST_DAY), 'date');
        $now = now();
        $rows = [];
        foreach ($this->c->classes as $name => $class) {
            $teacher = $this->c->homeroom[$name] ?? $this->c->admin;
            foreach ($this->c->pupils($name) as $studentId) {
                foreach ($days as $date) {
                    $roll = DemoContext::pick("{$studentId}:{$date}", 100);
                    $rows[] = [
                        'class_id' => $class->id, 'student_id' => $studentId, 'term_id' => $term->id, 'attendance_date' => $date,
                        'status' => match (true) {
                            $roll < 3 => 'absent', $roll < 5 => 'late', $roll < 6 => 'excused', default => 'present',
                        },
                        'note' => null, 'recorded_by' => $teacher->id, 'version' => 1, 'created_at' => $now, 'updated_at' => $now,
                    ];
                    if (count($rows) === 2000) {
                        $this->insert('daily_attendance', $rows, 'demo.attendance_imported');
                    }
                }
            }
        }
        $this->insert('daily_attendance', $rows, 'demo.attendance_imported');

        // One cleared register, so the trash has something in it.
        app(ClearRegisterAction::class)->execute(['class_id' => $this->c->classes['Nursery']->id, 'date' => $days[count($days) - 2]], $this->c->admin);

        foreach ($this->c->classes as $name => $class) {
            if ($this->c->pupils($name) !== []) {
                app(SyncTermTotalsAction::class)->execute($class->id, $term->id, $this->c->admin);
            }
        }
    }

    private function release(): void
    {
        foreach (Section::orderBy('sort_order')->get() as $section) {
            app(ReleaseSectionResultsAction::class)->execute($this->c->levelTerm(1, EntryKinds::level($section->code)), $section, $this->c->admin);
        }
    }

    /** One correction after release, so the history screen is not empty. */
    private function correct(): void
    {
        $studentId = $this->c->pupils('Year 4A')[0];
        $levelTerm = $this->c->levelTerm(1, 'primary');
        $subject = Subject::whereIn('id', SchemeReportSubject::query()->select('subject_id'))->where('name', 'Mathematics')->firstOrFail();
        $score = DB::table('numeric_scores')->where(['student_id' => $studentId, 'subject_id' => $subject->id, 'level_term_id' => $levelTerm->id])->where('status', 'entered')->orderBy('id')->first();
        $mark = (int) $score->value;

        app(CorrectResultAction::class)->execute([
            'level_term_id' => $levelTerm->id, 'subject_id' => $subject->id, 'student_id' => $studentId, 'reason' => 'Demo: a mark was mistyped',
            'cells' => [['component_id' => $score->scheme_component_id, 'value' => $mark > 50 ? $mark - 3 : $mark + 3, 'version' => (int) $score->version]],
        ], $this->c->admin);
    }
}
