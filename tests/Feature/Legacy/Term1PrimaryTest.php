<?php

namespace Tests\Feature\Legacy;

use App\Modules\Assessment\Models\CpaRating;
use App\Modules\Assessment\Models\NumericScore;
use App\Modules\Assessment\Models\RatingScaleOption;
use App\Modules\Assessment\Models\SchemeComponent;
use App\Modules\Assessment\Models\SchemeSkillCompetency;
use App\Modules\Assessment\Models\SkillRating;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Subject;
use Illuminate\Support\Facades\DB;

/** 13c: primary Scores_Numeric, Report_Absences, Scores_CPA, Scores_Skill and Student_Transfers (R14-R20, R26). */
class Term1PrimaryTest extends Term1TestCase
{
    private const NUM = ['AdmissionNo', 'ClassName', 'SubjectName', 'AcademicYear', 'Term', 'AssessmentType', 'Score', 'EnteredBy', 'EnteredAt'];

    private SchoolClass $classA;

    private SchoolClass $classB;

    private Subject $math;

    private Subject $english;

    private Student $ann;

    protected function setUp(): void
    {
        parent::setUp();
        $this->classA = $this->classOf('Year 3');
        $this->classB = SchoolClass::where('year_group_id', $this->classA->year_group_id)->where('id', '!=', $this->classA->id)->orderBy('id')->firstOrFail();
        $this->math = $this->subject('Mathematics', 'primary');
        $this->english = $this->subject('English', 'primary');
        $this->mapSubject($this->math, 'Mathematics', 'primary');
        $this->mapSubject($this->english, 'English', 'primary');
        $this->mapSubject($this->subject('Art', 'primary'), 'Art', 'primary');
        $this->ann = $this->pupil('ADM-P1', $this->classA, 'primary');
        $this->links();
    }

    /** @param  list<list<string>>  $numeric  rows without the header */
    private function book(array $numeric = [], array $extra = []): void
    {
        $this->sheet($extra + [
            'Subjects' => [['SubjectName', 'Track', 'SubjectType', 'IsActive'], ['Mathematics', 'Numeric', 'Academic', 'TRUE'], ['English', 'Numeric', 'Academic', 'TRUE']],
            'Scores_Numeric' => array_merge([self::NUM], $numeric),
        ]);
    }

    private function num(string $adm, string $subject, string $type, string $score, string $class = 'Year 3A', string $year = '2026-2027', string $term = 'Term 1'): array
    {
        return [$adm, $class, $subject, $year, $term, $type, $score, 'teacher', '2026-09-01'];
    }

    private function marksStep(array $decisions = ['scope' => 'yes']): array
    {
        $this->primary('term1-marks');
        $args = is_file($this->reviewDir.'/term1-marks-primary-review.csv') ? ['--sign-off' => $this->sign('term1-marks-primary-review.csv', $decisions)] : [];

        return $this->primary('term1-marks', true, $args);
    }

    private function cells(Student $s, Subject $subject): array
    {
        return NumericScore::where(['student_id' => $s->id, 'subject_id' => $subject->id])->get()
            ->mapWithKeys(fn ($n) => [SchemeComponent::find($n->scheme_component_id)->key => $n->status === 'absent' ? 'ABS' : (float) $n->value])->all();
    }

    public function test_three_assessments_become_three_cells_and_the_class_name_is_not_a_key(): void
    {
        $this->book([$this->num('ADM-P1', 'Mathematics', 'Monthly', '80'), $this->num('ADM-P1', 'Mathematics', 'Midterm', '70', 'Year 5B'), $this->num('ADM-P1', 'Mathematics', 'Endterm', '90.5')]);
        [$code, $out] = $this->marksStep();

        $this->assertSame(0, $code, $out);
        $this->assertEquals(['monthly' => 80.0, 'midterm' => 70.0, 'endterm' => 90.5], $this->cells($this->ann, $this->math));
        $this->assertStringContainsString('CLASS_DIFFERS 1', $out);
        $this->assertStringContainsString('CELL_NEW 3', $out);
    }

    public function test_a_dry_run_changes_no_table_and_the_second_apply_changes_nothing(): void
    {
        $this->book([$this->num('ADM-P1', 'Mathematics', 'Monthly', '80')]);
        $before = $this->everything();
        $this->primary('term1-marks');
        $this->assertSame($before, $this->everything());

        $this->marksStep();
        $after = $this->everything();
        $signed = $this->sign('term1-marks-primary-review.csv', ['scope' => 'yes']);
        [, $out] = $this->primary('term1-marks', true, ['--sign-off' => $signed]);

        $this->assertSame($after, $this->everything());
        $this->assertStringContainsString('CELL_UNCHANGED 1', $out);
    }

    public function test_year_and_term_scope_and_unreadable_values(): void
    {
        $this->book([
            $this->num('ADM-P1', 'Mathematics', 'Monthly', '80'),
            $this->num('ADM-P1', 'Mathematics', 'Midterm', '70', 'Year 3A', '2025-2026'),
            $this->num('ADM-P1', 'English', 'Monthly', '70', 'Year 3A', '2026-2027', 'Term 2'),
            $this->num('ADM-P1', 'English', 'Midterm', '70', 'Year 3A', 'sometime'),
            $this->num('ADM-P1', 'English', 'Endterm', ''),
            $this->num('ADM-P1', 'English', 'Monthly', 'ABS'),
            $this->num('ADM-P1', 'Mathematics', 'Endterm', '85,5'),
            $this->num('ADM-P1', 'Mathematics', 'Quiz', '50'),
        ]);
        [, $out] = $this->marksStep();

        $this->assertSame(1, NumericScore::count());
        $this->assertStringContainsString('OUT_OF_SCOPE 2', $out);
        $this->assertStringContainsString('YEAR_UNKNOWN 1', $out);
        $this->assertStringContainsString('CELL_BLANK 1', $out);
        $this->assertStringContainsString('VALUE_TEXT 2', $out);
        $this->assertStringContainsString('COMPONENT_UNKNOWN 1', $out);
        $this->assertStringNotContainsString('85,5', $out);
    }

    public function test_marks_for_unknown_students_and_subjects_are_held_by_code(): void
    {
        $this->subject('Music', 'primary');
        $this->mapSubject($this->subject('Music', 'primary'), 'Music', 'primary');
        $this->book([$this->num('ADM-NOBODY', 'Mathematics', 'Monthly', '80'), $this->num('ADM-P1', 'Geology', 'Monthly', '80'), $this->num('ADM-P1', 'Music', 'Monthly', '80')]);
        [, $out] = $this->marksStep();

        $this->assertSame(0, NumericScore::count());
        $this->assertStringContainsString('STUDENT_NOT_IMPORTED 1', $out);
        $this->assertStringContainsString('SUBJECT_NOT_OFFERED 2', $out);
    }

    public function test_the_same_mark_twice_merges_and_different_values_follow_the_signed_decision(): void
    {
        $this->book([$this->num('ADM-P1', 'Mathematics', 'Monthly', '80'), $this->num('ADM-P1', 'Mathematics', 'Monthly', '80'),
            $this->num('ADM-P1', 'English', 'Monthly', '60'), $this->num('ADM-P1', 'English', 'Monthly', '65')]);
        $this->primary('term1-marks');
        [$code, $out] = $this->primary('term1-marks', true, ['--sign-off' => $this->sign('term1-marks-primary-review.csv', ['scope' => 'yes'])]);
        $this->assertSame(1, $code);
        $this->assertStringContainsString('SIGNOFF_INCOMPLETE dupscore', $out);
        $this->assertSame(0, NumericScore::count());

        [, $out] = $this->primary('term1-marks', true, ['--sign-off' => $this->sign('term1-marks-primary-review.csv', ['scope' => 'yes', 'dupscore' => 'last'])]);
        $this->assertStringContainsString('DUPLICATE_SAME 1', $out);
        $this->assertEquals(['monthly' => 65.0], $this->cells($this->ann, $this->english));
        $this->assertEquals(['monthly' => 80.0], $this->cells($this->ann, $this->math));
    }

    public function test_absence_fills_only_empty_cells_and_never_a_typed_mark(): void
    {
        $this->book([$this->num('ADM-P1', 'Mathematics', 'Midterm', '70')], ['Report_Absences' => [['AdmissionNo', 'AcademicYear', 'Term', 'AssessmentType', 'MarkedBy', 'MarkedAt'],
            ['ADM-P1', '2026-2027', 'Term 1', 'Midterm', 'teacher', '2026-10-01'], ['ADM-P1', '2026-2027', 'Term 1', 'Midterm', 'teacher', '2026-10-01']]]);
        [, $out] = $this->marksStep();

        $this->assertEquals(['midterm' => 70.0], $this->cells($this->ann, $this->math), 'a typed mark stays');
        $this->assertEquals(['midterm' => 'ABS'], $this->cells($this->ann, $this->english));
        $this->assertStringContainsString('ABSENCE_KEPT_MARK 1', $out);
        $this->assertStringContainsString('DUPLICATE_SAME 1', $out);
        $absent = NumericScore::where('status', 'absent')->count();
        $this->assertGreaterThan(1, $absent, 'every report subject without a mark');

        $after = $this->everything();
        [, $again] = $this->primary('term1-marks', true, ['--sign-off' => $this->sign('term1-marks-primary-review.csv', ['scope' => 'yes'])]);
        $this->assertSame($after, $this->everything());
        $this->assertStringContainsString('ABSENCE_UNCHANGED', $again);
    }

    public function test_remarks_are_counted_and_nothing_is_written_for_them(): void
    {
        $this->book([], ['Report_Remarks' => [['AdmissionNo', 'AcademicYear', 'Term', 'Remark', 'UpdatedBy', 'UpdatedAt'], ['ADM-P1', '2026-2027', 'Term 1', 'Works hard', 'teacher', '2026-10-01']]]);
        $before = $this->everything();
        [, $out] = $this->primary('term1-marks');

        $this->assertStringContainsString('REMARKS_HELD 1', $out);
        $this->assertStringNotContainsString('Works hard', $out);
        $this->assertSame($before, $this->everything());
    }

    public function test_cpa_ratings_map_by_subject_and_criterion_and_unknown_names_are_held(): void
    {
        $head = ['AdmissionNo', 'ClassName', 'Criterion', 'AcademicYear', 'Term', 'Rating', 'EnteredBy', 'EnteredAt'];
        $row = fn ($crit, $rating) => ['ADM-P1', 'Year 3A', $crit, '2026-2027', 'Term 1', $rating, 't', '2026-10-01'];
        $this->book([], ['Scores_CPA' => [$head, $row('Art|Technique & Skills', 'Proficient'), $row('Art|Technique & Skills', 'Developing'), $row('Art|Made up', 'Proficient'),
            $row('Art|Creativity & Imagination', 'Brilliant'), $row('Geology|Technique & Skills', 'Proficient'), $row('Art|Effort & Presentation', '')]]);
        [$code, $out] = $this->primary('term1-ratings', true);

        $this->assertSame(0, $code, $out);
        $this->assertSame(1, CpaRating::count());
        $this->assertSame('Developing', RatingScaleOption::find(CpaRating::first()->rating_option_id)->label, 'the last row for a key wins');
        $this->assertStringContainsString('DUPLICATE_LAST_KEPT 1', $out);
        $this->assertStringContainsString('CRITERION_UNKNOWN 1', $out);
        $this->assertStringContainsString('RATING_UNKNOWN 1', $out);
        $this->assertStringContainsString('SUBJECT_NOT_OFFERED 1', $out);
        $this->assertStringContainsString('CELL_BLANK 1', $out);

        CpaRating::query()->update(['rating_option_id' => RatingScaleOption::where('label', 'Proficient')->value('id')]);
        $after = $this->everything();
        [, $again] = $this->primary('term1-ratings', true);
        $this->assertStringContainsString('CELL_DIFFERS 1', $again);
        $this->assertSame($after, $this->everything());
    }

    public function test_skill_ratings_use_the_scheme_of_the_class_and_a_missing_tab_is_a_line(): void
    {
        $this->book();
        [$code, $out] = $this->primary('term1-ratings', true);
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('TAB_MISSING_SCORES_SKILL', $out);

        $nursery = $this->classOf('Nursery');
        $kid = $this->pupil('ADM-N1', $nursery, 'primary');
        $competency = SchemeSkillCompetency::orderBy('id')->firstOrFail();
        $option = RatingScaleOption::where('rating_scale_id', DB::table('scheme_versions')->where('id', $competency->scheme_version_id)->value('rating_scale_id'))->orderBy('id')->firstOrFail();
        $this->book([], ['Scores_Skill' => [['AdmissionNo', 'ClassName', 'Competency', 'AcademicYear', 'Term', 'Rating', 'EnteredBy', 'EnteredAt'],
            ['ADM-N1', 'Nursery', $competency->legacy_name, '2026-2027', 'Term 1', $option->label, 't', '2026-10-01']]]);
        [$code, $out] = $this->primary('term1-ratings', true);

        $this->assertSame(0, $code, $out);
        $this->assertSame(1, SkillRating::where('student_id', $kid->id)->count(), $out);
    }

    public function test_transfers_add_history_once_and_the_marks_follow_the_pupil(): void
    {
        DB::table('student_enrollments')->where('student_id', $this->ann->id)->update(['class_id' => $this->classB->id]);
        $nameA = 'Year 3'.$this->classA->stream;
        $nameB = 'Year 3'.$this->classB->stream;
        $this->book([$this->num('ADM-P1', 'Mathematics', 'Monthly', '80', $nameA), $this->num('ADM-P1', 'Mathematics', 'Endterm', '90', $nameB)], ['Student_Transfers' => [
            ['AdmissionNo', 'FromClass', 'ToClass', 'TransferredBy', 'TransferredAt', 'Reason'], ['ADM-P1', $nameA, $nameB, 'admin', '2026-09-10', 'moved'], ['ADM-P1', $nameA, $nameB, 'admin', '2027-03-01', 'late']]]);

        [, $dry] = $this->primary('term1-transfers');
        $this->assertSame(1, Enrollment::where('status', 'active')->where('student_id', $this->ann->id)->count());
        $this->assertStringContainsString('OUT_OF_SCOPE 1', $dry);
        [$code, $out] = $this->primary('term1-transfers', true);

        $this->assertSame(0, $code, $out);
        $moved = Enrollment::where('student_id', $this->ann->id)->where('status', 'transferred')->get();
        $this->assertCount(1, $moved);
        $this->assertSame([$this->classA->id, '2026-09-10'], [$moved[0]->class_id, $moved[0]->ends_on->toDateString()]);
        $this->assertSame($this->classB->id, Enrollment::where('student_id', $this->ann->id)->where('status', 'active')->value('class_id'));

        $after = $this->everything();
        [, $again] = $this->primary('term1-transfers', true);
        $this->assertSame($after, $this->everything());
        $this->assertStringContainsString('TRANSFER_EXISTS 1', $again);

        $this->marksStep();
        $this->assertEquals(['monthly' => 80.0, 'endterm' => 90.0], $this->cells($this->ann, $this->math));
    }

    public function test_a_broken_chain_waits_for_a_signed_decision(): void
    {
        $this->book([], ['Student_Transfers' => [['AdmissionNo', 'FromClass', 'ToClass', 'TransferredBy', 'TransferredAt', 'Reason'],
            ['ADM-P1', 'Year 3'.$this->classB->stream, 'Year 3'.$this->classA->stream, 'admin', '2026-09-10', '']]]);
        // The pupil is in class A and the move says B to A: that chain ends where the pupil is, so it is fine; now make it end elsewhere.
        DB::table('student_enrollments')->where('student_id', $this->ann->id)->update(['class_id' => $this->classB->id]);
        $this->primary('term1-transfers');
        $this->assertFileExists($this->reviewDir.'/term1-transfers-review.csv');

        [$code, $out] = $this->primary('term1-transfers', true, ['--sign-off' => $this->sign('term1-transfers-review.csv', [])]);
        $this->assertSame(1, $code);
        $this->assertStringContainsString('SIGNOFF_INCOMPLETE transfer', $out);

        $this->primary('term1-transfers', true, ['--sign-off' => $this->sign('term1-transfers-review.csv', ['transfer' => 'skip'])]);
        $this->assertSame(0, Enrollment::where('status', 'transferred')->count());
        $this->primary('term1-transfers', true, ['--sign-off' => $this->sign('term1-transfers-review.csv', ['transfer' => 'apply'])]);
        $this->assertSame(1, Enrollment::where('status', 'transferred')->count());
    }

    public function test_no_personal_value_appears_in_any_primary_output(): void
    {
        $this->book([$this->num('ADM-P1', 'Mathematics', 'Monthly', '80')]);
        $out = $this->marksStep()[1].$this->primary('term1-parity')[1].$this->primary('term1-state')[1].$this->primary('term1-transfers')[1];
        foreach ([$this->ann->first_name, $this->ann->last_name, 'ADM-P1'] as $secret) {
            $this->assertStringNotContainsString($secret, $out);
        }
    }
}
