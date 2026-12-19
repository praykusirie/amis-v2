<?php

namespace Tests\Feature\Legacy;

use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Assessment\Models\NumericScore;
use App\Modules\Assessment\Models\SchemeComponent;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Subject;
use Illuminate\Support\Facades\DB;

/** 13c: v1 assessment_scores of Term 1 into numeric_scores (R1-R14, R27-R30). */
class Term1V1MarksTest extends Term1TestCase
{
    private SchoolClass $class;

    private Subject $math;

    private Student $ann;

    protected function setUp(): void
    {
        parent::setUp();
        $this->class = $this->classOf('Year 10');
        $this->math = $this->subject('Mathematics', 'igcse');
        $this->mapSubject($this->math, 1);
        $this->ann = $this->pupil(101, $this->class);
        $this->links();
    }

    /** Signs the scope row and applies the marks step. */
    private function marks(array $decisions = [], bool $apply = true, array $opts = []): array
    {
        $this->v1('term1-marks', false, $opts);
        $args = $opts + (is_file($this->reviewDir.'/term1-marks-v1-review.csv') ? ['--sign-off' => $this->sign('term1-marks-v1-review.csv', $decisions + ['scope' => 'yes'])] : []);

        return $this->v1('term1-marks', $apply, $args);
    }

    private function cell(Student $s, string $key): ?NumericScore
    {
        $level = $this->lt['secondary']->id;

        return NumericScore::where(['student_id' => $s->id, 'subject_id' => $this->math->id, 'level_term_id' => $level])
            ->whereIn('scheme_component_id', SchemeComponent::where('key', $key)->pluck('id'))->first();
    }

    public function test_every_term1_step_refuses_a_wrong_confirm_target(): void
    {
        foreach (['term1-links', 'term1-optional', 'term1-marks', 'term1-parity', 'term1-freeze', 'term1-state'] as $step) {
            [$code, $out] = $this->v1($step, false, ['--confirm-target' => 'amis_v2_real']);
            $this->assertSame(1, $code, $step);
            $this->assertStringContainsString('REFUSED CONFIRM_TARGET_MISMATCH', $out, $step);
            $this->assertStringStartsWith('TARGET ', $out, $step);
        }
        foreach (['term1-links', 'term1-transfers', 'term1-marks', 'term1-ratings', 'term1-parity', 'term1-freeze', 'term1-state'] as $step) {
            [$code, $out] = $this->primary($step, false, ['--confirm-target' => 'amis_v2_real']);
            $this->assertSame(1, $code, $step);
            $this->assertStringContainsString('REFUSED CONFIRM_TARGET_MISMATCH', $out, $step);
        }
    }

    public function test_one_v1_row_becomes_five_cells_through_the_year_group_link(): void
    {
        $this->score(1, 101, 1);
        [$code, $out] = $this->marks();

        $this->assertSame(0, $code, $out);
        foreach (['cl1' => 80, 'cl2' => 70, 'cl3' => 90, 'midterm' => 60, 'endterm' => 75] as $key => $value) {
            $this->assertEquals($value, $this->cell($this->ann, $key)->value, $key);
            $this->assertSame('entered', $this->cell($this->ann, $key)->status);
        }
        $this->assertStringContainsString('CELL_NEW 5', $out);
    }

    public function test_a_dry_run_changes_no_table(): void
    {
        $this->score(1, 101, 1);
        $before = $this->everything();
        [$code] = $this->v1('term1-marks');

        $this->assertSame(0, $code);
        $this->assertSame($before, $this->everything());
    }

    public function test_the_second_apply_changes_nothing(): void
    {
        $this->score(1, 101, 1);
        $this->marks();
        $after = $this->everything();
        [, $out] = $this->applyV1('term1-marks', 'term1-marks-v1-review.csv', ['scope' => 'yes']);

        $this->assertSame($after, $this->everything());
        $this->assertStringContainsString('CELL_UNCHANGED 5', $out);
        $this->assertStringNotContainsString('CELL_NEW', $out);
    }

    public function test_only_term_one_of_the_current_year_is_read(): void
    {
        $this->score(1, 101, 1);
        $this->score(2, 101, 1, ['term' => 'Term 2']);
        $this->score(3, 101, 1, ['academic_year' => '2025/26', 'academic_year_id' => 1]);
        $this->score(4, 101, 1, ['academic_year' => 'next year', 'academic_year_id' => null]);
        $this->score(5, 101, 1, ['term' => 'Term']);
        [, $out] = $this->marks();

        $this->assertSame(5, NumericScore::count());
        $this->assertStringContainsString('ROW_IN_SCOPE 1', $out);
        $this->assertStringContainsString('OUT_OF_SCOPE 2', $out);
        $this->assertStringContainsString('YEAR_UNKNOWN 1', $out);
        $this->assertStringContainsString('TERM_UNNAMED 1', $out);
    }

    public function test_the_scope_row_needs_a_signed_yes(): void
    {
        $this->score(1, 101, 1);
        $this->v1('term1-marks');
        [$code, $out] = $this->v1('term1-marks', true, ['--sign-off' => $this->sign('term1-marks-v1-review.csv', [])]);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('SIGNOFF_INCOMPLETE scope', $out);
        $this->assertSame(0, NumericScore::count());
    }

    public function test_year_text_and_year_id_rules(): void
    {
        $this->score(1, 101, 1, ['academic_year_id' => null]);
        $this->score(2, 101, 1, ['academic_year' => '2026/2027', 'academic_year_id' => 1, 'cl1' => 11]);
        [, $dry] = $this->v1('term1-marks');

        $this->assertStringContainsString('YEAR_FROM_TEXT 1', $dry);
        $this->assertStringContainsString('YEAR_MISMATCH 1', $dry);
        $this->assertStringContainsString('as-2', $dry);
        $this->assertSame(0, NumericScore::count(), 'a mismatch row is never written before it is decided');

        [$code, $out] = $this->v1('term1-marks', true, ['--sign-off' => $this->sign('term1-marks-v1-review.csv', ['scope' => 'yes', 'rowyear' => 'skip', 'dupscore' => 'last'])]);
        $this->assertSame(0, $code, $out);
        $this->assertSame(5, NumericScore::count());
    }

    public function test_the_first_cell_locks_the_link_with_one_audit_and_a_rerun_adds_none(): void
    {
        $this->score(1, 101, 1);
        $link = LevelTermScheme::where('level_term_id', $this->lt['secondary']->id)->where('year_group_id', $this->class->year_group_id)->where('entry_kind', 'numeric')->firstOrFail();
        $this->assertNull($link->locked_at);

        $this->marks();
        $this->assertNotNull($link->fresh()->locked_at);
        $this->assertSame(1, AuditEvent::where('action', 'assessment.term_link_locked')->count());
        $this->applyV1('term1-marks', 'term1-marks-v1-review.csv', ['scope' => 'yes']);
        $this->assertSame(1, AuditEvent::where('action', 'assessment.term_link_locked')->count());
    }

    public function test_value_shapes_are_counted_and_never_printed(): void
    {
        $this->score(1, 101, 1, ['cl1' => 187.5, 'cl2' => -4.25, 'cl3' => null, 'midterm_score' => 0]);
        [, $out] = $this->marks();

        $this->assertStringContainsString('VALUE_OVER_100 1', $out);
        $this->assertStringContainsString('VALUE_NEGATIVE 1', $out);
        $this->assertStringNotContainsString('187', $out);
        $this->assertStringNotContainsString('4.25', $out);
    }

    public function test_blank_is_not_zero_and_a_real_zero_is_kept(): void
    {
        $this->score(1, 101, 1, ['cl1' => null, 'cl2' => 0, 'cl3' => null, 'midterm_score' => null, 'endterm_score' => null]);
        $this->marks();

        $this->assertNull($this->cell($this->ann, 'cl1'));
        $this->assertEquals(0, $this->cell($this->ann, 'cl2')->value);
        $this->assertSame(1, NumericScore::count());
    }

    public function test_marks_for_unknown_students_subjects_and_unplaced_pupils_are_held_by_code(): void
    {
        $this->score(1, 999, 1);
        $this->score(2, 101, 77);
        $inactive = $this->subject('Retired', 'igcse');
        $inactive->update(['is_active' => false]);
        $this->mapSubject($inactive, 3);
        $this->score(3, 101, 3);
        $loose = $this->pupil(102, $this->class, 'v1', 'left');
        DB::table('student_enrollments')->where('student_id', $loose->id)->delete();
        $this->score(4, 102, 1);
        [, $out] = $this->marks();

        $this->assertSame(0, NumericScore::count());
        $this->assertStringContainsString('STUDENT_NOT_IMPORTED 1', $out);
        $this->assertStringContainsString('SUBJECT_NOT_OFFERED 2', $out);
        $this->assertStringContainsString('NO_ENROLMENT 1', $out);
    }

    public function test_a_year_group_without_a_link_holds_its_marks(): void
    {
        $class = $this->classOf('Year 12');
        $this->pupil(103, $class);
        $a = $this->subject('Mathematics', 'a_level');
        $this->mapSubject($a, 1);
        LevelTermScheme::where('year_group_id', $class->year_group_id)->where('level_term_id', $this->lt['secondary']->id)->delete();
        $this->score(1, 103, 1);
        [, $out] = $this->marks();

        $this->assertStringContainsString('NO_TERM_LINK 1', $out);
        $this->assertSame(0, NumericScore::count());
    }

    public function test_a_cell_that_exists_with_another_value_is_held_and_never_overwritten(): void
    {
        $this->score(1, 101, 1);
        $this->marks();
        NumericScore::where('student_id', $this->ann->id)->whereIn('scheme_component_id', SchemeComponent::where('key', 'cl1')->pluck('id'))->update(['value' => 55]);
        [, $out] = $this->applyV1('term1-marks', 'term1-marks-v1-review.csv', ['scope' => 'yes']);

        $this->assertStringContainsString('MARK_DIFFERS_IN_V2 1', $out);
        $this->assertStringContainsString('CELL_UNCHANGED 4', $out);
        $this->assertEquals(55, $this->cell($this->ann, 'cl1')->value);
    }

    public function test_imported_marks_have_no_entered_by_and_one_audit_event_per_chunk(): void
    {
        foreach (range(1, 5) as $i) {
            $this->pupil(200 + $i, $this->class);
            $this->score($i, 200 + $i, 1);
        }
        $this->marks([], true, ['--chunk' => 2]);

        $this->assertSame(25, NumericScore::count());
        $this->assertSame(0, NumericScore::whereNotNull('entered_by')->count());
        $events = AuditEvent::where('action', 'legacy.term1_marks_imported')->get();
        $this->assertCount(3, $events);
        $this->assertSame(['legacy import'], $events->pluck('actor_name')->unique()->values()->all());
    }

    public function test_rows_off_the_25_25_50_rule_are_counted_by_id(): void
    {
        $this->score(1, 101, 1, ['final_percentage' => 99]);
        $this->score(2, 101, 1, ['id' => 2, 'subject_id' => 1, 'academic_year' => '2025/26', 'academic_year_id' => 1]);
        [, $out] = $this->v1('term1-marks');

        $this->assertStringContainsString('V1_POINTS_DIFFER 1', $out);
        $this->assertStringContainsString('as-1', $out);
    }

    public function test_the_same_student_and_subject_twice_follows_the_signed_decision(): void
    {
        $this->score(1, 101, 1, ['cl1' => 10]);
        $this->score(2, 101, 1, ['cl1' => 20]);
        [, $dry] = $this->v1('term1-marks');
        $this->assertStringContainsString('dup-1', file_get_contents($this->reviewDir.'/term1-marks-v1-review.csv'));
        $this->assertSame(0, NumericScore::count());

        [$code, $out] = $this->v1('term1-marks', true, ['--sign-off' => $this->sign('term1-marks-v1-review.csv', ['scope' => 'yes'])]);
        $this->assertSame(1, $code);
        $this->assertStringContainsString('SIGNOFF_INCOMPLETE dupscore', $out);

        $this->v1('term1-marks', true, ['--sign-off' => $this->sign('term1-marks-v1-review.csv', ['scope' => 'yes', 'dupscore' => 'last'])]);
        $this->assertEquals(20, $this->cell($this->ann, 'cl1')->value);
        $this->assertSame(5, NumericScore::count());
    }

    public function test_review_keys_start_with_a_letter_and_a_signed_file_stays_valid_on_rerun(): void
    {
        $this->score(1, 101, 1);
        $this->score(2, 101, 1, ['cl1' => 20]);
        $this->v1('term1-marks');
        foreach (file($this->reviewDir.'/term1-marks-v1-review.csv', FILE_IGNORE_NEW_LINES) as $i => $line) {
            if ($i >= 2) {
                $this->assertMatchesRegularExpression('/^[a-z]+,[a-z][a-z0-9-]*,/', $line);
            }
        }
        $signed = $this->sign('term1-marks-v1-review.csv', ['scope' => 'yes', 'dupscore' => 'last']);
        $this->v1('term1-marks', true, ['--sign-off' => $signed]);
        $first = $this->everything();
        [$code] = $this->v1('term1-marks', true, ['--sign-off' => $signed]);

        $this->assertSame(0, $code, 'the same signed file is not stale after the apply');
        $this->assertSame($first, $this->everything());
    }

    public function test_no_personal_value_appears_in_any_output_or_summary_file(): void
    {
        $this->score(1, 101, 1);
        $out = $this->marks()[1];
        $out .= $this->v1('term1-marks')[1].$this->v1('term1-parity')[1].$this->v1('term1-state')[1];
        foreach (glob($this->reviewDir.'/summary-*.txt') as $f) {
            $out .= file_get_contents($f);
        }
        foreach ([$this->ann->first_name, $this->ann->last_name, (string) $this->ann->admission_number] as $secret) {
            $this->assertStringNotContainsString($secret, $out);
        }
        $this->assertDoesNotMatchRegularExpression('/\b(80|70|90|60|75)\.\d\d\b/', $out);
    }

    public function test_a_database_error_prints_class_and_names_only(): void
    {
        $this->score(1, 101, 1);
        $this->v1('term1-marks');
        $signed = $this->sign('term1-marks-v1-review.csv', ['scope' => 'yes']);
        DB::listen(function ($q): void {
            if (str_contains($q->sql, 'insert into `numeric_scores`')) {
                throw new \RuntimeException('boom with a secret value 81234');
            }
        });
        [$code, $out] = $this->v1('term1-marks', true, ['--sign-off' => $signed]);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('ERROR RuntimeException', $out);
        $this->assertStringNotContainsString('81234', $out);
    }

    public function test_query_count_per_chunk_does_not_depend_on_the_chunk_size(): void
    {
        foreach (range(1, 24) as $i) {
            $this->pupil(300 + $i, $this->class);
            $this->score($i, 300 + $i, 1);
        }
        $queries = function (int $chunk): int {
            $n = 0;
            DB::listen(function () use (&$n): void {
                $n++;
            });
            $this->v1('term1-marks', false, ['--chunk' => $chunk]);

            return $n;
        };
        $q24 = $queries(24);
        $q12 = $queries(12);
        $q6 = $queries(6);

        $perChunk = $q12 - $q24;
        $this->assertLessThanOrEqual(8, $perChunk, 'queries for one extra chunk');
        $this->assertSame(2 * $perChunk, $q6 - $q12, 'every further chunk costs the same, rows do not');
    }

    public function test_four_hundred_students_stay_far_below_the_memory_target(): void
    {
        foreach (range(1, 400) as $i) {
            $this->pupil(500 + $i, $this->class);
            $this->score($i, 500 + $i, 1);
        }
        $before = memory_get_usage(true);
        $this->marks([], true, ['--chunk' => 100]);
        $this->assertSame(2000, NumericScore::count());
        $this->assertLessThan(32 * 1024 * 1024, memory_get_peak_usage(true) - $before);
    }
}
