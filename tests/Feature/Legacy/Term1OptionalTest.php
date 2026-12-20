<?php

namespace Tests\Feature\Legacy;

use App\Modules\Assessment\Models\NumericScore;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\StudentSubject;
use App\Modules\Core\Models\Subject;

/** 13c owner addition: term1-optional makes the optional-subject rows of a class that has none from its Term 1 marks. */
class Term1OptionalTest extends Term1TestCase
{
    private SchoolClass $class;

    private Subject $math;

    private Subject $french;

    private Student $ann;

    private Student $ben;

    private Student $cy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->class = $this->classOf('Year 11');
        $this->math = $this->subject('Mathematics', 'igcse');
        $this->french = $this->subject('French', 'igcse', true);
        $this->mapSubject($this->math, 1);
        $this->mapSubject($this->french, 2);
        $this->ann = $this->pupil(101, $this->class);
        $this->ben = $this->pupil(102, $this->class);
        $this->cy = $this->pupil(103, $this->class);
        $this->score(1, 101, 2);
        $this->score(2, 101, 1);
        $this->score(3, 102, 1);
        $this->score(4, 103, 2, ['cl1' => null, 'cl2' => null, 'cl3' => null, 'midterm_score' => null, 'endterm_score' => null]);
        $this->links();
    }

    private function sign2(string $decision = 'yes'): string
    {
        $this->v1('term1-optional');

        return $this->sign('term1-optional-v1-review.csv', ['optfrommarks' => $decision]);
    }

    public function test_a_dry_run_asks_per_class_and_writes_nothing(): void
    {
        $before = $this->everything();
        [$code, $out] = $this->v1('term1-optional');

        $this->assertSame(0, $code, $out);
        $this->assertSame($before, $this->everything());
        $this->assertStringContainsString('OPTFROMMARKS_PAIRS 1', $out);
        $this->assertStringContainsString("class-{$this->class->id}", file_get_contents($this->reviewDir.'/term1-optional-v1-review.csv'));
        $this->assertStringNotContainsString($this->ann->first_name, $out);
    }

    public function test_it_refuses_to_write_without_a_signed_decision_for_the_class(): void
    {
        $this->v1('term1-optional');
        [$none] = $this->v1('term1-optional', true);
        [$code, $out] = $this->v1('term1-optional', true, ['--sign-off' => $this->sign('term1-optional-v1-review.csv', [])]);

        $this->assertSame(1, $none);
        $this->assertSame(1, $code);
        $this->assertStringContainsString('SIGNOFF_INCOMPLETE optfrommarks', $out);
        $this->assertSame(0, StudentSubject::count());
    }

    public function test_a_no_leaves_the_class_alone(): void
    {
        [, $out] = $this->v1('term1-optional', true, ['--sign-off' => $this->sign2('no')]);

        $this->assertStringContainsString('OPTFROMMARKS_DECLINED 1', $out);
        $this->assertSame(0, StudentSubject::count());
    }

    public function test_a_signed_yes_gives_the_subject_only_to_students_with_a_mark_in_it(): void
    {
        [$code, $out] = $this->v1('term1-optional', true, ['--sign-off' => $this->sign2()]);

        $this->assertSame(0, $code, $out);
        $rows = StudentSubject::all();
        $this->assertCount(1, $rows, 'Ben has no French mark, Cy has a blank one, Mathematics is not optional');
        $this->assertSame([$this->ann->id, $this->french->id, $this->class->id, $this->year->id], [$rows[0]->student_id, $rows[0]->subject_id, $rows[0]->class_id, $rows[0]->academic_year_id]);
        $this->assertNull($rows[0]->assigned_by);
        $this->assertSame(1, AuditEvent::where('action', 'legacy.student_subjects_from_marks')->count());
        $this->assertStringContainsString('OPTIONAL_CREATED 1', $out);
    }

    public function test_a_class_that_already_has_optional_rows_is_left_alone(): void
    {
        StudentSubject::create(['student_id' => $this->ben->id, 'subject_id' => $this->french->id, 'class_id' => $this->class->id, 'academic_year_id' => $this->year->id]);
        $before = $this->everything();
        [, $out] = $this->v1('term1-optional');

        $this->assertStringContainsString('OPTFROMMARKS_CLASS_HAS_ROWS 1', $out);
        $this->assertStringNotContainsString('OPTFROMMARKS_PAIRS', $out, 'a class with rows never gets the whole-class proposal');
        $this->assertSame($before, $this->everything());
        $this->assertStringNotContainsString('optfrommarks', file_get_contents($this->reviewDir.'/term1-optional-v1-review.csv'));
    }

    public function test_an_existing_row_for_the_same_pupil_and_subject_is_never_overwritten(): void
    {
        $other = $this->classOf('Year 10');
        $row = StudentSubject::create(['student_id' => $this->ann->id, 'subject_id' => $this->french->id, 'class_id' => $other->id, 'academic_year_id' => $this->year->id]);
        [$code, $out] = $this->v1('term1-optional', true, ['--sign-off' => $this->sign2()]);

        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('OPTIONAL_EXISTS 1', $out);
        $this->assertSame(1, StudentSubject::count());
        $this->assertSame($other->id, $row->fresh()->class_id);
    }

    public function test_the_second_apply_changes_nothing(): void
    {
        $signed = $this->sign2();
        $this->v1('term1-optional', true, ['--sign-off' => $signed]);
        $after = $this->everything();
        [$code, $out] = $this->v1('term1-optional', true, ['--sign-off' => $signed]);

        $this->assertSame(0, $code, $out);
        $this->assertSame($after, $this->everything());
        $this->assertStringContainsString('OPTFROMMARKS_CLASS_HAS_ROWS 1', $out);
        $this->assertStringContainsString('OPTFROMMARKS_PAIRS 1', $out, 'our own class stays in the plan, so the signed file is really re-checked');
    }

    /** Ben already holds French; Ann has a French mark and no row. */
    private function classWithRows(): void
    {
        StudentSubject::create(['student_id' => $this->ben->id, 'subject_id' => $this->french->id, 'class_id' => $this->class->id, 'academic_year_id' => $this->year->id]);
    }

    private function signPairs(string $decision = 'yes'): string
    {
        $this->v1('term1-optional');

        return $this->sign('term1-optional-v1-review.csv', ['optpairfrommarks' => $decision]);
    }

    public function test_a_pair_with_marks_and_no_row_is_asked_for_and_a_dry_run_writes_nothing(): void
    {
        $this->classWithRows();
        $before = $this->everything();
        [$code, $out] = $this->v1('term1-optional');

        $this->assertSame(0, $code, $out);
        $this->assertSame($before, $this->everything());
        $this->assertStringContainsString('OPTPAIR_WITH_MARKS 1', $out);
        $this->assertStringContainsString('OPTPAIR_MISSING 1', $out);
        $this->assertStringContainsString("pair-{$this->class->id}-{$this->french->id}", file_get_contents($this->reviewDir.'/term1-optional-v1-review.csv'));
        $this->assertStringNotContainsString($this->ann->first_name, $out);
    }

    public function test_pairs_are_refused_without_a_signed_decision(): void
    {
        $this->classWithRows();
        $this->v1('term1-optional');
        [$code, $out] = $this->v1('term1-optional', true, ['--sign-off' => $this->sign('term1-optional-v1-review.csv', [])]);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('SIGNOFF_INCOMPLETE optpairfrommarks', $out);
        $this->assertSame(1, StudentSubject::count());
    }

    public function test_a_signed_yes_adds_only_the_pupil_with_a_mark_and_leaves_existing_rows(): void
    {
        $this->classWithRows();
        $existing = StudentSubject::first();
        [$code, $out] = $this->v1('term1-optional', true, ['--sign-off' => $this->signPairs()]);

        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('OPTPAIR_CREATED 1', $out);
        $this->assertEqualsCanonicalizing([$this->ann->id, $this->ben->id], StudentSubject::pluck('student_id')->all(), 'Cy has a blank mark, so no row');
        $this->assertSame($existing->updated_at->toDateTimeString(), $existing->fresh()->updated_at->toDateTimeString());
        $this->assertNull(StudentSubject::where('student_id', $this->ann->id)->first()->assigned_by);
        $this->assertSame(1, AuditEvent::where('action', 'legacy.student_subjects_pair_from_marks')->count());
    }

    public function test_a_no_adds_nothing(): void
    {
        $this->classWithRows();
        [, $out] = $this->v1('term1-optional', true, ['--sign-off' => $this->signPairs('no')]);

        $this->assertStringContainsString('OPTPAIR_DECLINED 1', $out);
        $this->assertSame(1, StudentSubject::count());
    }

    public function test_the_pair_apply_is_quiet_the_second_time_and_the_signed_file_stays_valid(): void
    {
        $this->classWithRows();
        $signed = $this->signPairs();
        $this->v1('term1-optional', true, ['--sign-off' => $signed]);
        $after = $this->everything();
        [$code, $out] = $this->v1('term1-optional', true, ['--sign-off' => $signed]);

        $this->assertSame(0, $code, $out);
        $this->assertSame($after, $this->everything());
        $this->assertStringContainsString('OPTPAIR_WITH_MARKS 1', $out);
        $this->assertStringContainsString('OPTPAIR_MISSING 0', $out);
    }

    public function test_a_pupil_who_already_holds_the_subject_in_another_class_is_not_asked_for_again(): void
    {
        $this->classWithRows();
        $other = $this->classOf('Year 10');
        $row = StudentSubject::create(['student_id' => $this->ann->id, 'subject_id' => $this->french->id, 'class_id' => $other->id, 'academic_year_id' => $this->year->id]);
        $before = $this->everything();
        [, $out] = $this->v1('term1-optional');

        $this->assertStringNotContainsString('OPTPAIR_WITH_MARKS', $out);
        $this->assertSame($before, $this->everything());
        $this->assertSame($other->id, $row->fresh()->class_id);
    }

    public function test_the_marks_step_needs_it_first_for_those_marks_to_be_imported(): void
    {
        $this->v1('term1-marks');
        $signed = $this->sign('term1-marks-v1-review.csv', ['scope' => 'yes']);
        [, $without] = $this->v1('term1-marks', true, ['--sign-off' => $signed]);
        $this->assertStringContainsString('OPTIONAL_NOT_TAKEN 2', $without);
        $this->assertSame(0, NumericScore::where('subject_id', $this->french->id)->count());

        $this->v1('term1-optional', true, ['--sign-off' => $this->sign2()]);
        $this->v1('term1-marks', true, ['--sign-off' => $signed]);
        $this->assertSame(5, NumericScore::where('subject_id', $this->french->id)->count());
    }
}
