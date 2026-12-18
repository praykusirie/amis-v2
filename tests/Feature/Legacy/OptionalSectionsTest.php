<?php

namespace Tests\Feature\Legacy;

use App\Models\User;
use App\Modules\Legacy\Support\TargetGuard;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\LegacyFixture;

/** [13b B4, B5, B6] optional subjects, sections, term links. */
class OptionalSectionsTest extends TeachingTestCase
{
    private function optionalSetup(): void
    {
        $this->assignments([[3, 5, 2, null], [3, 5, 6, null], [4, 5, 2, null], [3, 1, 1, null]]);
        LegacyFixture::insert('student_subject_assignments', ['id' => 1, 'student_id' => 10, 'subject_id' => 2, 'class_id' => 5, 'assigned_at' => '2026-09-01 08:00:00']);
        LegacyFixture::insert('student_subject_assignments', ['id' => 2, 'student_id' => 10, 'subject_id' => 6, 'class_id' => 5, 'assigned_at' => '2026-09-01 08:00:00']);
        LegacyFixture::insert('student_subject_assignments', ['id' => 3, 'student_id' => 99, 'subject_id' => 2, 'class_id' => 5, 'assigned_at' => null]);
        LegacyFixture::insert('student_subjects', ['student_id' => 11, 'subject_id' => 2]);
        $this->teachingFoundation();
        $this->v1('subjects');
        $this->applyStep('subjects', 'v1-subjects-review.csv', ['opt-igcse-physics' => 'yes', 'OPT' => 'no', 'VARIANT' => 'keep']);
    }

    public function test_optional_rows_follow_the_signed_subject_rich_rows_win_and_a_missing_student_is_reported(): void
    {
        $this->optionalSetup();
        $before = $this->full();

        [, $dry] = $this->v1('optional');
        $this->assertSame($before, $this->full());
        $this->assertStringContainsString('OPTIONAL_IMPORT 2', $dry);
        $this->assertStringContainsString('STUDENT_NOT_IMPORTED 1', $dry);
        $this->assertStringContainsString('OPTIONAL_NOT_SIGNED 1', $dry);

        $this->v1('optional', true);

        $this->assertSame(2, DB::table('student_subjects')->count());
        $row = DB::table('student_subjects')->orderBy('id')->first();
        $this->assertNull($row->assigned_by, 'nobody assigned it in v2');
        $this->assertSame('2026-09-01 08:00:00', (string) $row->assigned_at);
        $this->assertSame(1, DB::table('audit_events')->where('action', 'legacy.student_subjects_imported')->count());
    }

    public function test_optional_rerun_is_quiet(): void
    {
        $this->optionalSetup();
        $this->v1('optional', true);
        $after = $this->full();
        $audits = DB::table('audit_events')->count();
        Carbon::setTestNow('2026-12-21 10:00:00');

        [, $out] = $this->v1('optional', true);

        $this->assertStringContainsString('OPTIONAL_UNCHANGED 2', $out);
        $this->assertSame($after, $this->full());
        $this->assertSame($audits, DB::table('audit_events')->count());
        Carbon::setTestNow();
    }

    public function test_sections_are_added_never_removed_and_a_leader_is_skipped(): void
    {
        $this->optionalSetup();
        $this->v1('assignments');
        $this->applyStep('assignments', 'v1-assignments-review.csv', ['YEARALL' => 'yes', 'ALIAS' => 'no']);
        $teacher = User::findOrFail($this->userId('ms.malkia@school.test'));
        $other = DB::table('sections')->where('code', 'a_level')->value('id');
        $teacher->sections()->attach($other);
        $before = $this->full();

        [, $dry] = $this->v1('sections');
        $this->assertSame($before, $this->full());
        $this->assertStringContainsString('SKIP_LEADER 2', $dry);

        $this->v1('sections', true);

        $codes = $teacher->fresh()->sections()->pluck('code')->all();
        $this->assertEqualsCanonicalizing(['a_level', 'igcse', 'lower_secondary'], $codes, 'existing section kept, two added');
        $after = $this->full();
        [, $again] = $this->v1('sections', true);
        $this->assertStringContainsString('SECTIONS_UNCHANGED', $again);
        $this->assertSame($after, $this->full());
    }

    public function test_term_links_dry_run_only_says_it_would_run(): void
    {
        $this->teachingFoundation();
        $before = $this->full();

        [, $dry] = $this->v1('termlinks');
        $this->assertStringContainsString('would run assessment:create-term-links', $dry);
        $this->assertSame($before, $this->full());

        [$code, $out] = $this->v1('termlinks', true);
        $this->assertSame(0, $code, $out);
        $this->assertStringNotContainsString('REFUSED', $out);
    }

    public function test_the_report_counts_teaching_setup_and_prints_no_personal_data(): void
    {
        $this->optionalSetup();
        $this->v1('optional', true);

        $this->artisan('legacy:report', ['--confirm-target' => TargetGuard::connectedDatabase()])
            ->expectsOutputToContain('subjects per section:')
            ->expectsOutputToContain('optional subjects: 1')
            ->expectsOutputToContain('classes without a homeroom')
            ->expectsOutputToContain('teachers without any assignment or class:')
            ->doesntExpectOutputToContain('@')
            ->assertSuccessful();
    }
}
