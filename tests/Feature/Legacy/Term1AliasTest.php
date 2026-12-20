<?php

namespace Tests\Feature\Legacy;

use App\Modules\Assessment\Models\NumericScore;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\StudentSubject;
use App\Modules\Core\Models\Subject;
use App\Modules\Legacy\Support\IdMap;
use Tests\Support\LegacyFixture;

/** 13c follow-up: the v1 subject ICT is IGCSE Computer Science, by a signed map row only. */
class Term1AliasTest extends Term1TestCase
{
    private SchoolClass $class;

    private Subject $cs;

    private Student $ann;

    private Student $ben;

    private Student $cy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->class = $this->classOf('Year 10');
        $this->cs = $this->subject('Computer Science', 'igcse', true);
        $this->mapSubject($this->cs, 3);
        foreach ([3 => 'Computer Science', 4 => 'ICT'] as $id => $name) {
            LegacyFixture::insert('subjects', ['id' => $id, 'subject_code' => "S{$id}", 'subject_name' => $name]);
        }
        $this->ann = $this->pupil(101, $this->class);
        $this->ben = $this->pupil(102, $this->class);
        $this->cy = $this->pupil(103, $this->class);
        $this->score(1, 101, 4);
        $this->score(2, 102, 4);
        $this->score(3, 102, 3);
        $this->score(4, 103, 3);
        $this->links();
    }

    private function signAlias(string $decision = 'yes'): string
    {
        $this->v1('term1-alias');

        return $this->sign('term1-alias-v1-review.csv', ['subjalias' => $decision]);
    }

    private function mapped(): ?int
    {
        return (new IdMap('v1'))->newId('subject', 's4-igcse');
    }

    public function test_a_dry_run_counts_rows_and_double_pupils_by_id_and_writes_nothing(): void
    {
        $before = $this->everything();
        [$code, $out] = $this->v1('term1-alias');
        $file = file_get_contents($this->reviewDir.'/term1-alias-v1-review.csv');

        $this->assertSame(0, $code, $out);
        $this->assertSame($before, $this->everything());
        $this->assertStringContainsString('ALIAS_MARK_ROWS 2', $out);
        $this->assertStringContainsString('ALIAS_DOUBLE_MARKS 1', $out);
        $this->assertStringContainsString('student:102', $out);
        $this->assertStringContainsString('subjalias-ict-computer-science', $file);
        $this->assertStringContainsString('rows=2;students=2;held=1', $file);
        $this->assertStringNotContainsString($this->ann->first_name, $out.$file);
    }

    public function test_it_needs_a_signed_decision(): void
    {
        $this->v1('term1-alias');
        [$none] = $this->v1('term1-alias', true);
        [$code, $out] = $this->v1('term1-alias', true, ['--sign-off' => $this->sign('term1-alias-v1-review.csv', [])]);

        $this->assertSame([1, 1], [$none, $code]);
        $this->assertStringContainsString('SIGNOFF_INCOMPLETE subjalias', $out);
        $this->assertNull($this->mapped());
    }

    public function test_a_no_maps_nothing(): void
    {
        [, $out] = $this->v1('term1-alias', true, ['--sign-off' => $this->signAlias('no')]);

        $this->assertStringContainsString('ALIAS_DECLINED 1', $out);
        $this->assertNull($this->mapped());
    }

    public function test_a_signed_yes_maps_ict_without_a_new_subject_and_a_rerun_changes_nothing(): void
    {
        $subjects = Subject::count();
        $signed = $this->signAlias();
        $this->v1('term1-alias', true, ['--sign-off' => $signed]);

        $this->assertSame($this->cs->id, $this->mapped());
        $this->assertSame($subjects, Subject::count());
        $this->assertSame(1, AuditEvent::where('action', 'legacy.subject_aliased')->count());

        $after = $this->everything();
        [$code, $out] = $this->v1('term1-alias', true, ['--sign-off' => $signed]);
        $this->assertSame(0, $code, $out);
        $this->assertSame($after, $this->everything());
        $this->assertStringContainsString('ALIAS_EXISTS 1', $out);
    }

    public function test_a_map_row_that_points_elsewhere_is_left(): void
    {
        $other = $this->subject('ICT', 'igcse', true);
        (new IdMap('v1'))->put('subject', [['legacy_id' => 's4-igcse', 'new_id' => $other->id, 'checksum' => null]]);
        [, $out] = $this->v1('term1-alias', true, ['--sign-off' => $this->signAlias()]);

        $this->assertStringContainsString('ALIAS_MAP_DIFFERS 1', $out);
        $this->assertSame($other->id, $this->mapped());
    }

    public function test_without_a_computer_science_subject_nothing_is_created(): void
    {
        $this->cs->update(['name' => 'Computing']);
        $subjects = Subject::count();
        [, $out] = $this->v1('term1-alias', true);

        $this->assertStringContainsString('ALIAS_TARGET_MISSING 1', $out);
        $this->assertSame($subjects, Subject::count());
    }

    public function test_after_the_alias_the_optional_and_marks_steps_read_ict_as_computer_science_and_hold_the_double_pupil(): void
    {
        $this->v1('term1-alias', true, ['--sign-off' => $this->signAlias()]);
        $this->v1('term1-optional');
        [$code, $out] = $this->v1('term1-optional', true, ['--sign-off' => $this->sign('term1-optional-v1-review.csv', ['optfrommarks' => 'yes'])]);
        $this->assertSame(0, $code, $out);
        $this->assertEqualsCanonicalizing([$this->ann->id, $this->ben->id, $this->cy->id], StudentSubject::where('subject_id', $this->cs->id)->pluck('student_id')->all());

        $this->v1('term1-marks');
        [$code, $out] = $this->v1('term1-marks', true, ['--sign-off' => $this->sign('term1-marks-v1-review.csv', ['scope' => 'yes'])]);
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('ALIAS_DOUBLE_MARKS 1', $out);
        $this->assertSame(5, NumericScore::where('student_id', $this->ann->id)->where('subject_id', $this->cs->id)->count());
        $this->assertSame(5, NumericScore::where('student_id', $this->ben->id)->count(), 'only the Computer Science row of the double pupil');
    }

    public function test_a_mismatch_year_row_still_holds_the_double_pupil(): void
    {
        $this->score(5, 101, 3, ['academic_year' => '2025-26']);
        [, $out] = $this->v1('term1-alias');

        $this->assertStringContainsString('ALIAS_DOUBLE_MARKS 2', $out);
    }

    public function test_a_class_filled_before_the_alias_gets_the_ict_pupil_through_the_pair_review(): void
    {
        $this->v1('term1-optional');
        $this->v1('term1-optional', true, ['--sign-off' => $this->sign('term1-optional-v1-review.csv', ['optfrommarks' => 'yes'])]);
        $this->assertNotContains($this->ann->id, StudentSubject::pluck('student_id')->all());

        $this->v1('term1-alias', true, ['--sign-off' => $this->signAlias()]);
        $this->v1('term1-optional');
        $signed = $this->sign('term1-optional-v1-review.csv', ['optfrommarks' => 'yes', 'optpairfrommarks' => 'yes']);
        [$code, $out] = $this->v1('term1-optional', true, ['--sign-off' => $signed]);

        $this->assertSame(0, $code, $out);
        $this->assertContains($this->ann->id, StudentSubject::where('subject_id', $this->cs->id)->pluck('student_id')->all());

        StudentSubject::where('student_id', $this->ann->id)->delete();
        [$code, $out] = $this->v1('term1-optional', true, ['--sign-off' => $signed]);
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('OPTPAIR_REMOVED_KEPT 1', $out);
        $this->assertNotContains($this->ann->id, StudentSubject::pluck('student_id')->all());
    }

    public function test_parity_compares_the_aliased_mark_and_skips_the_held_row(): void
    {
        $this->v1('term1-alias', true, ['--sign-off' => $this->signAlias()]);
        $this->v1('term1-optional');
        $this->v1('term1-optional', true, ['--sign-off' => $this->sign('term1-optional-v1-review.csv', ['optfrommarks' => 'yes'])]);
        $this->v1('term1-marks');
        $this->v1('term1-marks', true, ['--sign-off' => $this->sign('term1-marks-v1-review.csv', ['scope' => 'yes'])]);
        [$code, $out] = $this->v1('term1-parity');

        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('COMPARED 3', $out);
        $this->assertStringContainsString('DIFFERENT 0', $out);
    }
}
