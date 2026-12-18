<?php

namespace Tests\Feature\Legacy;

use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\TeacherAssignment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\LegacyFixture;

/** [13b B1, B2] v1 subjects and teacher assignments. */
class SubjectsAssignmentsTest extends TeachingTestCase
{
    private function subjectsApplied(): void
    {
        $this->assignments([[3, 1, 1, null], [3, 5, 1, null], [3, 3, 1, null], [3, 5, 2, null], [8, 3, 2, null], [3, 1, 5, null], [3, 1, 4, 'ALL']]);
        $this->teachingFoundation();
        $this->v1('subjects');
        $this->applyStep('subjects', 'v1-subjects-review.csv', ['OPT' => 'no', 'VARIANT' => 'keep']);
    }

    public function test_a_subject_used_in_three_sections_becomes_three_subjects_and_unused_ones_are_skipped(): void
    {
        $this->assignments([[3, 1, 1, null], [3, 5, 1, null], [3, 3, 1, null]]);
        $this->teachingFoundation();

        [, $dry] = $this->v1('subjects');

        $this->assertStringContainsString('SKIP_UNUSED_SUBJECT 5', $dry);
        $this->assertStringContainsString('SUBJECT_CREATE 3', $dry);
        $this->assertStringContainsString('expected after apply: 3 subject(s) created', $dry);
        $this->applyStep('subjects', 'v1-subjects-review.csv', ['OPT' => 'no']);
        $sections = Subject::with('section')->where('name', 'Mathematics')->get()->pluck('section.code')->sort()->values()->all();
        $this->assertSame(['a_level', 'igcse', 'lower_secondary'], $sections);
        $this->assertSame(['Academic'], Subject::pluck('subject_type')->unique()->values()->all());
    }

    public function test_the_dry_run_writes_nothing_and_prints_each_optional_proposal_with_its_counts(): void
    {
        $this->assignments([[3, 5, 2, null], [3, 3, 2, null], [3, 1, 1, null]]);
        $this->teachingFoundation();
        DB::table('legacy_id_map')->count();
        LegacyFixture::insert('student_subject_assignments', ['id' => 1, 'student_id' => 10, 'subject_id' => 2, 'class_id' => 5, 'assigned_at' => '2026-09-01 08:00:00']);
        $before = $this->full();
        $audits = DB::table('audit_events')->count();

        [, $out] = $this->v1('subjects');

        $this->assertSame($before, $this->full());
        $this->assertSame($audits, DB::table('audit_events')->count());
        $this->assertStringContainsString('OPT opt-igcse-physics section=igcse holders=1 population=2 proposal=yes', $out);
        $this->assertStringContainsString('OPT opt-a-level-physics section=a_level holders=0 population=1 proposal=yes', $out);
        $this->assertFileExists($this->reviewDir.'/v1-subjects-review.csv');
        $this->assertStringNotContainsString('opt-lower', $out);
    }

    public function test_an_optional_proposal_signed_yes_and_no_sets_the_flag_and_lower_secondary_is_never_optional(): void
    {
        $this->assignments([[3, 5, 2, null], [3, 3, 2, null], [3, 1, 1, null]]);
        $this->teachingFoundation();
        $this->v1('subjects');

        $this->applyStep('subjects', 'v1-subjects-review.csv', ['opt-igcse-physics' => 'yes', 'opt-a-level-physics' => 'no']);

        $this->assertTrue((bool) Subject::whereHas('section', fn ($q) => $q->where('code', 'igcse'))->where('name', 'Physics')->value('is_optional'));
        $this->assertFalse((bool) Subject::whereHas('section', fn ($q) => $q->where('code', 'a_level'))->where('name', 'Physics')->value('is_optional'));
        $this->assertFalse((bool) Subject::whereHas('section', fn ($q) => $q->where('code', 'lower_secondary'))->where('name', 'Mathematics')->value('is_optional'));
    }

    public function test_apply_without_a_sign_off_or_with_an_unsigned_optional_row_is_refused_naming_the_kind(): void
    {
        $this->assignments([[3, 5, 2, null]]);
        $this->teachingFoundation();
        $this->v1('subjects');
        $before = $this->full();

        [, $none] = $this->v1('subjects', true);
        [, $unsigned] = $this->applyStep('subjects', 'v1-subjects-review.csv', []);

        $this->assertStringContainsString('REFUSED SIGNOFF_REQUIRED', $none);
        $this->assertStringContainsString('REFUSED SIGNOFF_INCOMPLETE OPT 1 [opt-igcse-physics]', $unsigned);
        $this->assertSame($before, $this->full());
    }

    public function test_name_variants_are_held_and_a_name_that_matches_ignoring_case_is_one_subject(): void
    {
        $this->assignments([[3, 1, 1, null], [3, 1, 5, null], [3, 1, 2, null], [3, 1, 3, null]]);
        $this->teachingFoundation();

        [, $dry] = $this->v1('subjects');
        $this->assertStringContainsString('VARIANT 1', $dry);
        $this->applyStep('subjects', 'v1-subjects-review.csv', ['VARIANT' => 'keep']);

        $names = Subject::pluck('name')->sort()->values()->all();
        $this->assertSame(['Mathematic', 'Mathematics', 'Physics'], $names, 'Mathematic is not merged into Mathematics; " PHYSICS " is Physics');
        $this->assertSame(2, DB::table('legacy_id_map')->where('entity', 'subject')->whereIn('legacy_id', ['s2-lower_secondary', 's3-lower_secondary'])->distinct()->count('legacy_id'));
        $this->assertSame(1, DB::table('legacy_id_map')->where('entity', 'subject')->whereIn('legacy_id', ['s2-lower_secondary', 's3-lower_secondary'])->distinct()->count('new_id'));
    }

    public function test_subjects_rerun_is_quiet_and_never_changes_an_existing_flag(): void
    {
        $this->subjectsApplied();
        Subject::query()->update(['is_optional' => true]);
        Carbon::setTestNow('2026-12-21 10:00:00');
        $after = $this->full();
        $audits = DB::table('audit_events')->count();

        [, $out] = $this->applyStep('subjects', 'v1-subjects-review.csv', ['OPT' => 'no', 'VARIANT' => 'keep']);

        $this->assertStringContainsString('SUBJECT_UNCHANGED', $out);
        $this->assertStringNotContainsString('SUBJECT_CREATE', $out);
        $this->assertSame($after, $this->full());
        $this->assertSame($audits, DB::table('audit_events')->count());
        Carbon::setTestNow();
    }

    public function test_assignments_move_a_merged_teacher_to_the_keeper_and_a_repeated_row_is_not_added(): void
    {
        $this->assignments([[2, 1, 1, null], [3, 1, 1, null], [3, 3, 2, null], [3, 1, 1, '2025/26'], [7, 4, 5, null]]);
        $this->teachingFoundation();
        $this->v1('subjects');
        $this->applyStep('subjects', 'v1-subjects-review.csv', ['OPT' => 'no', 'VARIANT' => 'keep']);

        [, $dry] = $this->v1('assignments');
        $this->assertStringContainsString('SKIP_PAST_YEAR 1', $dry);
        $this->assertStringContainsString('ASSIGNMENT_DUPLICATE 1', $dry);
        $this->assertStringContainsString('year_label "2025/26" 1', $dry);
        $this->assertStringContainsString('year_label "NULL" 4', $dry);
        $this->assertFileExists($this->reviewDir.'/v1-assignments-review.csv');
        $this->assertSame(0, TeacherAssignment::count());

        $this->v1('assignments', true, ['--sign-off' => $this->sign('v1-assignments-review.csv', ['YEARALL' => 'yes'])]);

        $keeper = $this->userId('ms.malkia@school.test');
        $this->assertSame(3, TeacherAssignment::count());
        $this->assertSame(2, TeacherAssignment::where('user_id', $keeper)->count());
        $this->assertSame(1, TeacherAssignment::where('user_id', $this->userId('inna@school.test'))->count());
    }

    public function test_null_year_rows_wait_for_the_signed_row_and_an_unsigned_one_is_refused_by_kind(): void
    {
        $this->assignments([[3, 1, 1, null], [3, 3, 2, 'ALL']]);
        $this->teachingFoundation();
        $this->v1('subjects');
        $this->applyStep('subjects', 'v1-subjects-review.csv', ['OPT' => 'no', 'VARIANT' => 'keep']);
        $this->v1('assignments');

        [, $unsigned] = $this->v1('assignments', true, ['--sign-off' => $this->sign('v1-assignments-review.csv', [])]);
        $this->assertStringContainsString('REFUSED SIGNOFF_INCOMPLETE YEARALL 2 [yearall-all, yearall-null]', $unsigned);

        [, $no] = $this->v1('assignments', true, ['--sign-off' => $this->sign('v1-assignments-review.csv', ['yearall-null' => 'yes', 'yearall-all' => 'no'])]);
        $this->assertStringContainsString('ASSIGNMENT_YEAR_NOT_SIGNED 1', $no);
        $this->assertSame(1, TeacherAssignment::count());
    }

    public function test_an_unknown_year_label_stops_the_step_and_writes_nothing(): void
    {
        $this->assignments([[3, 1, 1, null], [3, 1, 1, '2031/32'], [3, 1, 1, '']]);
        $this->teachingFoundation();
        $this->v1('subjects');
        $this->applyStep('subjects', 'v1-subjects-review.csv', ['OPT' => 'no', 'VARIANT' => 'keep']);
        $before = $this->full();

        [$code, $out] = $this->v1('assignments');
        [$codeApply, $outApply] = $this->v1('assignments', true);

        $this->assertSame(1, $code);
        $this->assertSame(1, $codeApply);
        $this->assertStringContainsString('REFUSED ASSIGNMENT_YEAR_UNKNOWN 2', $out);
        $this->assertStringContainsString('year_label "2031/32" 1', $out);
        $this->assertSame($before, $this->full());
    }

    public function test_a_teacher_who_was_not_imported_is_listed_and_only_a_signed_alias_moves_the_rows(): void
    {
        $this->assignments([[9, 1, 6, null], [10, 1, 6, null], [3, 1, 1, null], [99, 1, 1, null]]);
        $this->teachingFoundation();
        $this->v1('subjects');
        $this->applyStep('subjects', 'v1-subjects-review.csv', ['OPT' => 'no', 'VARIANT' => 'keep']);
        $keeper = $this->userId('roy.tenth@school.test');
        $actorId = $this->actor->id;

        [, $dry] = $this->v1('assignments');
        $this->assertStringContainsString('TEACHER_NOT_IMPORTED 3', $dry);
        $this->assertStringContainsString('ALIAS 2', $dry);
        $rows = array_map('str_getcsv', file($this->reviewDir.'/v1-assignments-review.csv', FILE_IGNORE_NEW_LINES));
        $keys = array_column($rows, 1);
        $this->assertContains("alias-u9-u{$keeper}", $keys, 'same surname: the one imported account');
        $this->assertContains("alias-u10-u{$actorId}", $keys, 'same email: the existing v2 account');

        [, $unsigned] = $this->v1('assignments', true, ['--sign-off' => $this->sign('v1-assignments-review.csv', ['YEARALL' => 'yes'])]);
        $this->assertStringContainsString('SIGNOFF_INCOMPLETE ALIAS 2', $unsigned);

        $this->v1('assignments', true, ['--sign-off' => $this->sign('v1-assignments-review.csv', ['YEARALL' => 'yes', "alias-u9-u{$keeper}" => 'yes', "alias-u10-u{$actorId}" => 'no'])]);
        $this->assertSame(2, TeacherAssignment::count(), 'the keeper own row and the aliased row');
        $this->assertSame(0, TeacherAssignment::where('user_id', $actorId)->count(), 'a no moves nothing');
        $this->assertSame(1, DB::table('legacy_id_map')->where('entity', 'user_alias')->count());
    }

    public function test_a_sign_off_with_an_alias_key_the_plan_does_not_know_is_refused_and_nothing_is_written(): void
    {
        $this->assignments([[9, 1, 6, null]]);
        $this->teachingFoundation();
        $this->v1('subjects');
        $this->applyStep('subjects', 'v1-subjects-review.csv', ['OPT' => 'no', 'VARIANT' => 'keep']);
        $this->v1('assignments');
        $path = $this->sign('v1-assignments-review.csv', ['YEARALL' => 'yes']);
        file_put_contents($path, "alias-u9-u1,yes\n", FILE_APPEND);
        $path2 = $this->reviewDir.'/forged.csv';
        $lines = file($path, FILE_IGNORE_NEW_LINES);
        array_pop($lines);
        $lines[] = 'ALIAS,alias-u9-u424242,,,,,,yes';
        file_put_contents($path2, implode("\n", $lines)."\n");
        $before = $this->full();

        [, $out] = $this->v1('assignments', true, ['--sign-off' => $path2]);

        $this->assertStringContainsString('REFUSED SIGNOFF_UNKNOWN_KEY 1', $out);
        $this->assertSame($before, $this->full());
    }

    public function test_a_signed_file_is_stale_when_the_source_changed_and_a_rerun_with_the_same_file_stays_valid(): void
    {
        $this->assignments([[9, 1, 6, null], [3, 1, 1, null]]);
        $this->teachingFoundation();
        $this->v1('subjects');
        $this->applyStep('subjects', 'v1-subjects-review.csv', ['OPT' => 'no', 'VARIANT' => 'keep']);
        $this->v1('assignments');
        $keeper = $this->userId('roy.tenth@school.test');
        $path = $this->sign('v1-assignments-review.csv', ['YEARALL' => 'yes', "alias-u9-u{$keeper}" => 'yes']);

        $this->v1('assignments', true, ['--sign-off' => $path]);
        $after = $this->full();
        Carbon::setTestNow('2026-12-21 10:00:00');
        [, $again] = $this->v1('assignments', true, ['--sign-off' => $path]);

        $this->assertStringContainsString('ASSIGNMENT_UNCHANGED', $again);
        $this->assertStringNotContainsString('ASSIGNMENT_IMPORT', $again);
        $this->assertSame($after, $this->full());
        Carbon::setTestNow();

        $this->assignments([[10, 4, 6, null]]);
        [, $stale] = $this->v1('assignments', true, ['--sign-off' => $path]);
        $this->assertStringContainsString('REFUSED SIGNOFF_STALE', $stale);
    }

    public function test_a_dry_run_never_overwrites_a_review_file_that_already_holds_decisions(): void
    {
        $this->assignments([[3, 5, 2, null]]);
        $this->teachingFoundation();
        $this->v1('subjects');
        $file = $this->reviewDir.'/v1-subjects-review.csv';
        copy($this->sign('v1-subjects-review.csv', ['OPT' => 'yes']), $file); // signed in place
        $before = file_get_contents($file);

        [, $out] = $this->v1('subjects');

        $this->assertStringContainsString('REFUSED REVIEW_FILE_HAS_DECISIONS', $out);
        $this->assertSame($before, file_get_contents($file));
    }

    public function test_a_subject_held_only_through_the_legacy_student_pairs_is_not_skipped_as_unused(): void
    {
        $this->assignments([[3, 1, 1, null]]);
        LegacyFixture::insert('student_subjects', ['student_id' => 11, 'subject_id' => 2]);
        $this->teachingFoundation();

        [, $out] = $this->v1('subjects');

        $this->assertStringContainsString('opt-igcse-physics', $out);
        $this->assertStringNotContainsString('subject:2,', explode('SKIP_UNUSED_SUBJECT ids:', $out)[1] ?? '');
    }

    public function test_a_signed_optional_yes_for_a_subject_that_already_exists_is_reported_not_applied(): void
    {
        $this->assignments([[3, 5, 2, null]]);
        $this->teachingFoundation();
        Subject::create(['section_id' => DB::table('sections')->where('code', 'igcse')->value('id'), 'name' => 'Physics', 'subject_type' => 'Academic', 'is_optional' => false, 'is_active' => true]);
        $this->v1('subjects');

        [, $out] = $this->applyStep('subjects', 'v1-subjects-review.csv', ['opt-igcse-physics' => 'yes', 'OPT' => 'no']);

        $this->assertStringContainsString('OPT_NOT_APPLIED_EXISTING 1', $out);
        $this->assertFalse((bool) Subject::where('name', 'Physics')->value('is_optional'));
    }
}
