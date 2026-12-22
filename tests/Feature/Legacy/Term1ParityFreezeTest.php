<?php

namespace Tests\Feature\Legacy;

use App\Modules\Assessment\Models\NumericScore;
use App\Modules\Assessment\Models\ResultRelease;
use App\Modules\Assessment\Models\ResultSnapshot;
use App\Modules\Assessment\Models\SchemeComponent;
use App\Modules\Assessment\Services\CalculationService;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\CurrentLevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Subject;
use App\Modules\Legacy\Support\PrimarySheetFormula;
use LogicException;

/** 13c: parity, freeze and term state (R21-R25), v1 and primary. Golden JS values come from node on fake numbers. */
class Term1ParityFreezeTest extends Term1TestCase
{
    private SchoolClass $class;

    private Subject $math;

    private Student $ann;

    private Student $ben;

    protected function setUp(): void
    {
        parent::setUp();
        $this->class = $this->classOf('Year 10');
        $this->math = $this->subject('Mathematics', 'igcse');
        $this->mapSubject($this->math, 1);
        $this->ann = $this->pupil(101, $this->class);
        $this->ben = $this->pupil(102, $this->class);
        $this->links();
    }

    private function v1Marks(): void
    {
        $this->v1('term1-marks');
        $this->v1('term1-marks', true, ['--sign-off' => $this->sign('term1-marks-v1-review.csv', ['scope' => 'yes'])]);
    }

    private function parityFile(array $decisions): string
    {
        $this->v1('term1-parity');

        return $this->sign('term1-parity-v1-review.csv', $decisions);
    }

    private function snapshots(): int
    {
        return ResultSnapshot::count();
    }

    public function test_the_script_arithmetic_matches_the_real_javascript_engine(): void
    {
        $cases = [[[84, 85, 84], 84.3], [[84.35], 84.4], [[70, 71], 70.5], [[69, 70, 70], 69.7], [[88, 89, 89], 88.7], [[81, 82], 81.5], [[55, 56, 56, 56], 55.8], [[90], 90.0], [[0, 0, 1], 0.3]];
        foreach ($cases as [$scores, $expected]) {
            $this->assertSame($expected, PrimarySheetFormula::average($scores), json_encode($scores));
        }
        foreach ([[0.125, '0.13'], [0.375, '0.38'], [1.005, '1.00'], [2.675, '2.67'], [81.125, '81.13'], [1.45, '1.45']] as [$x, $expected]) {
            $this->assertSame($expected, PrimarySheetFormula::toFixed2($x), (string) $x);
        }
        $this->assertSame('81.10', PrimarySheetFormula::overall([81.1, 82.3, 79.9]));
        $this->assertSame('72.97', PrimarySheetFormula::overall([66.7, 70.3, 81.9]));
        $this->assertSame('A*', PrimarySheetFormula::grade(90.0));
        $this->assertSame('A', PrimarySheetFormula::grade(89.99));
        $this->assertSame('U', PrimarySheetFormula::grade(39.9));
        $this->assertSame(85.0, PrimarySheetFormula::parseFloat('85abc'));
        $this->assertNull(PrimarySheetFormula::parseFloat('abc'));
        $this->assertNull(PrimarySheetFormula::average(['', 'x', -4]));
    }

    public function test_v1_parity_counts_equal_and_different_and_prints_only_ids(): void
    {
        $this->score(1, 101, 1);
        $this->score(2, 102, 1, ['final_percentage' => 99, 'letter_grade' => 'A*']);
        $this->score(3, 999, 1);
        $this->v1Marks();
        $before = $this->everything();
        [$code, $out] = $this->v1('term1-parity');

        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('COMPARED 2', $out);
        $this->assertStringContainsString('EQUAL 1', $out);
        $this->assertStringContainsString('DIFFERENT 1', $out);
        $this->assertStringContainsString("pd-{$this->ben->id}-{$this->math->id}", $out);
        $this->assertStringContainsString('BOTH 1', $out);
        $this->assertDoesNotMatchRegularExpression('/(?<![\w:-])99(?![\w-])/', $out, 'the mark, not the digits inside an id');
        $this->assertSame($before, $this->everything(), 'parity writes nothing, even with --apply');
        $this->v1('term1-parity', true);
        $this->assertSame($before, $this->everything());
    }

    public function test_v1_parity_names_a_letter_only_difference(): void
    {
        $this->score(1, 101, 1, ['letter_grade' => 'E']);
        $this->v1Marks();
        [, $out] = $this->v1('term1-parity');

        $this->assertStringContainsString('GRADE 1', $out);
    }

    public function test_freeze_refuses_without_a_signed_parity_file_and_writes_nothing_on_a_dry_run(): void
    {
        $this->score(1, 101, 1);
        $this->v1Marks();
        [$dry, $out] = $this->v1('term1-freeze');
        $this->assertSame(0, $dry);
        $this->assertSame(0, $this->snapshots());

        [$code, $out] = $this->v1('term1-freeze', true);
        $this->assertSame(1, $code);
        $this->assertStringContainsString('SIGNOFF_REQUIRED', $out);
        [$code, $out] = $this->v1('term1-freeze', true, ['--sign-off' => $this->parityFile([])]);
        $this->assertSame(1, $code);
        $this->assertStringContainsString('SIGNOFF_INCOMPLETE freeze', $out);
        $this->assertSame(0, $this->snapshots());
    }

    public function test_a_stale_parity_file_is_refused(): void
    {
        $this->score(1, 101, 1);
        $this->v1Marks();
        $signed = $this->parityFile(['freeze' => 'yes']);
        $this->score(2, 102, 1);
        $this->v1Marks();
        [$code, $out] = $this->v1('term1-freeze', true, ['--sign-off' => $signed]);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('SIGNOFF_STALE', $out);
        $this->assertSame(0, $this->snapshots());
    }

    public function test_frozen_results_never_recompute_and_a_rerun_adds_nothing(): void
    {
        $this->score(1, 101, 1);
        $this->v1Marks();
        $lt = $this->lt['secondary']->id;
        $computed = app(CalculationService::class)->results($lt, [$this->ann->id])[$this->ann->id][$this->math->id];
        $signed = $this->parityFile(['freeze' => 'yes']);
        [$code, $out] = $this->v1('term1-freeze', true, ['--sign-off' => $signed]);

        $this->assertSame(0, $code, $out);
        $snap = ResultSnapshot::firstOrFail();
        $this->assertSame([1, null, $this->ann->id], [$snap->snapshot_version, $snap->created_by, $snap->student_id]);
        $this->assertSame(1, AuditEvent::where('action', 'legacy.term1_results_frozen')->count());

        NumericScore::where('student_id', $this->ann->id)->update(['value' => 5]);
        $frozen = app(CalculationService::class)->results($lt, [$this->ann->id])[$this->ann->id][$this->math->id];
        $this->assertSame('snapshot', $frozen['source']);
        $this->assertSame($computed['final'], $frozen['final']);
        $this->assertSame($computed['grade'], $frozen['grade']);
        $this->assertSame($computed['parts'], $frozen['parts']);

        $after = $this->everything();
        [$code, $again] = $this->v1('term1-freeze', true, ['--sign-off' => $signed]);
        $this->assertSame(0, $code, $again);
        $this->assertSame($after, $this->everything());
        $this->expectException(LogicException::class);
        $snap->update(['result_type' => 'x']);
    }

    public function test_a_difference_is_frozen_only_when_accepted_and_otherwise_left_alone(): void
    {
        $this->score(1, 101, 1);
        $this->score(2, 102, 1, ['final_percentage' => 12, 'letter_grade' => 'U']);
        $this->v1Marks();
        $held = $this->parityFile(['freeze' => 'yes', 'paritydiff' => 'hold']);
        [, $out] = $this->v1('term1-freeze', true, ['--sign-off' => $held]);

        $this->assertSame([$this->ann->id], ResultSnapshot::pluck('student_id')->all());
        $this->assertStringContainsString('FREEZE_SKIPPED 1', $out);

        $accepted = $this->parityFile(['freeze' => 'yes', 'paritydiff' => 'accept']);
        $this->v1('term1-freeze', true, ['--sign-off' => $accepted]);
        $this->assertEqualsCanonicalizing([$this->ann->id, $this->ben->id], ResultSnapshot::pluck('student_id')->all());
    }

    public function test_release_needs_a_signature_frozen_results_and_a_closed_term(): void
    {
        $this->score(1, 101, 1);
        $this->v1Marks();
        $pointers = CurrentLevelTerm::count();
        $this->v1('term1-state');
        $yes = $this->sign('term1-state-v1-review.csv', ['termstate' => 'yes']);

        [$code, $out] = $this->v1('term1-state', true);
        $this->assertSame(1, $code);
        $this->assertStringContainsString('SIGNOFF_REQUIRED', $out);

        [, $out] = $this->v1('term1-state', true, ['--sign-off' => $yes]);
        $this->assertStringContainsString('TERM_CLOSED 1', $out);
        $this->assertStringContainsString('RELEASE_REFUSED_UNFROZEN 1', $out);
        $this->assertFalse((bool) $this->lt['secondary']->fresh()->results_released);

        $this->v1('term1-freeze', true, ['--sign-off' => $this->parityFile(['freeze' => 'yes'])]);
        [, $out] = $this->v1('term1-state', true, ['--sign-off' => $yes]);
        $this->assertStringContainsString('RESULTS_RELEASED 1', $out);
        $this->assertStringContainsString('ALREADY_CLOSED 1', $out);
        $fresh = $this->lt['secondary']->fresh();
        $this->assertSame(['closed', true, true], [$fresh->status, (bool) $fresh->is_locked, (bool) $fresh->results_released]);
        $this->assertSame(3, ResultRelease::visible()->where('level_term_id', $fresh->id)->count(), 'one release record per secondary section, written by the same action as a school release');
        $this->assertSame('open', $this->lt['primary']->fresh()->status, 'the other level is untouched');
        $this->assertSame($pointers, CurrentLevelTerm::count(), 'the current-term pointer is never moved');

        $after = $this->everything();
        [, $out] = $this->v1('term1-state', true, ['--sign-off' => $yes]);
        $this->assertSame($after, $this->everything());
        $this->assertStringContainsString('ALREADY_RELEASED 1', $out);
    }

    public function test_freeze_refuses_while_a_difference_has_no_decision(): void
    {
        $this->score(1, 101, 1);
        $this->score(2, 102, 1, ['final_percentage' => 12, 'letter_grade' => 'U']);
        $this->v1Marks();
        $undecided = $this->parityFile(['freeze' => 'yes']);
        [$code, $out] = $this->v1('term1-freeze', true, ['--sign-off' => $undecided]);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('SIGNOFF_INCOMPLETE', $out);
        $this->assertSame(0, $this->snapshots());
    }

    public function test_release_is_refused_when_the_term_was_not_closed(): void
    {
        $this->score(1, 101, 1);
        $this->v1Marks();
        $this->v1('term1-freeze', true, ['--sign-off' => $this->parityFile(['freeze' => 'yes'])]);
        $this->v1('term1-state');
        $file = $this->sign('term1-state-v1-review.csv', ['close-secondary-term-1' => 'no', 'release-secondary-term-1' => 'yes']);
        [, $out] = $this->v1('term1-state', true, ['--sign-off' => $file]);

        $this->assertStringContainsString('RELEASE_REFUSED_NOT_CLOSED 1', $out);
        $this->assertFalse((bool) $this->lt['secondary']->fresh()->results_released);
    }

    public function test_a_no_decision_changes_nothing(): void
    {
        $this->score(1, 101, 1);
        $this->v1Marks();
        $this->v1('term1-state');
        $before = $this->everything();
        $this->v1('term1-state', true, ['--sign-off' => $this->sign('term1-state-v1-review.csv', ['termstate' => 'no'])]);

        $this->assertSame($before, $this->everything());
        $this->assertSame('open', $this->lt['secondary']->fresh()->status);
    }

    public function test_primary_parity_freeze_and_queue_counts(): void
    {
        $class = $this->classOf('Year 3');
        $pupil = $this->pupil('ADM-P1', $class, 'primary');
        $math = $this->subject('Mathematics', 'primary');
        $english = $this->subject('English', 'primary');
        $this->mapSubject($math, 'Mathematics', 'primary');
        $this->mapSubject($english, 'English', 'primary');
        $row = fn ($subject, $type, $score) => ['ADM-P1', 'Year 3A', $subject, '2026-2027', 'Term 1', $type, $score, 't', '2026-09-01'];
        $queue = fn ($status) => ['ADM-P1', '2026-2027', 'Term 1', $status];
        $this->sheet([
            'Subjects' => [['SubjectName', 'Track', 'SubjectType', 'IsActive'], ['Mathematics', 'Numeric', 'Academic', 'TRUE'], ['English', 'Numeric', 'Academic', 'TRUE']],
            'Scores_Numeric' => [['AdmissionNo', 'ClassName', 'SubjectName', 'AcademicYear', 'Term', 'AssessmentType', 'Score', 'EnteredBy', 'EnteredAt'],
                $row('Mathematics', 'Monthly', '80'), $row('Mathematics', 'Midterm', '70'), $row('Mathematics', 'Endterm', '90'),
                $row('English', 'Monthly', '60'), $row('English', 'Midterm', '65'), $row('English', 'Endterm', '70')],
            'Reports_Queue' => [['AdmissionNo', 'AcademicYear', 'Term', 'Status'], $queue('Sent'), $queue('Sent'), $queue('Approved'), $queue('Pending Review'), ['ADM-P1', '2025-2026', 'Term 1', 'Sent']],
        ]);
        $this->primary('term1-marks');
        $this->primary('term1-marks', true, ['--sign-off' => $this->sign('term1-marks-primary-review.csv', ['scope' => 'yes'])]);

        [$code, $out] = $this->primary('term1-parity');
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('COMPARED 3', $out);
        $this->assertStringContainsString('EQUAL 3', $out);
        $this->assertStringContainsString('DIFFERENT 0', $out);

        $monthly = SchemeComponent::where('key', 'monthly')->pluck('id');
        NumericScore::where('student_id', $pupil->id)->where('subject_id', $english->id)->whereIn('scheme_component_id', $monthly)->update(['value' => 66]);
        [, $out] = $this->primary('term1-parity');
        $this->assertStringContainsString('DIFFERENT 2', $out, 'the subject and the overall');
        NumericScore::where('student_id', $pupil->id)->where('subject_id', $english->id)->whereIn('scheme_component_id', $monthly)->update(['value' => 60]);

        $this->primary('term1-parity');
        $signed = $this->sign('term1-parity-primary-review.csv', ['freeze' => 'yes']);
        [$code, $out] = $this->primary('term1-freeze', true, ['--sign-off' => $signed]);
        $this->assertSame(0, $code, $out);
        $this->assertSame(2, ResultSnapshot::where('student_id', $pupil->id)->count());

        [, $out] = $this->primary('term1-state');
        $this->assertStringContainsString('QUEUE_SENT 2', $out);
        $this->assertStringContainsString('QUEUE_APPROVED 1', $out);
        $this->assertStringContainsString('QUEUE_PENDING 1', $out);
        $this->assertStringNotContainsString('ADM-P1', $out);
        [, $out] = $this->primary('term1-state', true, ['--sign-off' => $this->sign('term1-state-primary-review.csv', ['termstate' => 'yes'])]);
        $this->assertStringContainsString('RELEASE_REFUSED_QUEUE_NOT_SENT 1', $out);
        $this->assertSame(['closed', false], [$this->lt['primary']->fresh()->status, (bool) $this->lt['primary']->fresh()->results_released], 'cards still Approved or Pending: close, but do not release (Q4)');
        $this->assertSame('open', $this->lt['secondary']->fresh()->status);
    }
}
