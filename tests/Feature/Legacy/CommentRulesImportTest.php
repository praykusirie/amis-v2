<?php

namespace Tests\Feature\Legacy;

use App\Modules\Assessment\Models\AssessmentScheme;
use App\Modules\Assessment\Models\CommentRule;
use App\Modules\Assessment\Models\GradeScale;
use App\Modules\Assessment\Models\SchemeVersion;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Legacy\Support\IdMap;
use App\Modules\Legacy\Support\ReviewFile;
use App\Modules\Legacy\Support\TargetGuard;
use Database\Seeders\AssessmentSchemeSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\Support\LegacyFixture;

/** Slice 4a2: v1 comment_rules into v2 comment_rules. Fake rows and fake wording only. */
class CommentRulesImportTest extends LegacyImportTestCase
{
    private const FILE = 'comment-rules-v1-review.csv';

    /** A sentence nobody could mistake for real output: it must never reach the screen or the review file. */
    private const WORDS = 'SENTINEL-WORDING-{name}-did-well';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AssessmentSchemeSeeder::class);
        Schema::connection('legacy')->dropIfExists('comment_rules');
        Schema::connection('legacy')->create('comment_rules', fn (Blueprint $t) => [$t->integer('id'), $t->integer('stage_id'), $t->decimal('min_score', 5, 2), $t->decimal('max_score', 5, 2), $t->string('grade_label', 5), $t->text('template_text'), $t->integer('is_active')->default(1)]);
    }

    protected function tearDown(): void
    {
        Schema::connection('legacy')->dropIfExists('comment_rules');
        parent::tearDown();
    }

    private function rule(int $id, int $stage, float $min, float $max, string $label, ?string $text = null, int $active = 1): void
    {
        LegacyFixture::insert('comment_rules', ['id' => $id, 'stage_id' => $stage, 'min_score' => $min, 'max_score' => $max, 'grade_label' => $label, 'template_text' => $text ?? self::WORDS, 'is_active' => $active]);
    }

    /** One row of every outcome. Stage 1 lower secondary, 2 IGCSE, 3 A-Level, 99 unknown. */
    private function world(): void
    {
        $this->rule(1, 2, 70, 79.99, 'B');                                   // IMPORT
        $this->rule(2, 1, 81, 100, 'A');                                     // IMPORT, top band
        $this->rule(3, 3, 40, 49, 'E', null, 0);                             // IMPORT, inactive
        $this->rule(4, 2, 60, 70, 'C');                                      // RANGE_DIFFERS
        $this->rule(5, 2, 50, 59, 'Z');                                      // LABEL_NOT_IN_SCALE
        $this->rule(6, 2, 50, 59, 'D', '<b>'.self::WORDS.'</b>');           // TEMPLATE_TOKENS
        $this->rule(7, 2, 40, 49, 'E', 'Hello {nmae}');                      // TEMPLATE_TOKENS
        $this->rule(8, 2, 30, 39, 'F', "   \n ");                            // TEMPLATE_INVALID
        $this->rule(9, 1, 66, 80, 'B');                                      // IMPORT
        $this->rule(10, 1, 66, 80, 'B', 'A second wording for the same grade'); // DUPLICATE_SCALE_LABEL
        $this->rule(11, 99, 80, 89, 'B');                                    // STAGE_NO_SCALE
        $this->rule(12, 3, 70, 79, 'B', str_repeat('x', 501));               // TEMPLATE_INVALID
    }

    private function csv(): string
    {
        return (string) file_get_contents($this->reviewDir.'/'.self::FILE);
    }

    /** @return array<string, string> rule id => kind */
    private function kinds(): array
    {
        $out = [];
        foreach (ReviewFile::read($this->reviewDir.'/'.self::FILE)['rows'] as $row) {
            $out[$row['legacy_id']] = $row['kind'];
        }

        return $out;
    }

    private function signed(array $decisions = ['IMPORT' => 'import', 'RANGE_DIFFERS' => 'skip']): string
    {
        $this->v1('comment-rules');

        return $this->sign(self::FILE, $decisions);
    }

    public function test_a_dry_run_gives_every_row_one_code_and_writes_nothing(): void
    {
        $this->world();
        $before = $this->snapshot() + ['comment_rules' => CommentRule::count()];

        [$code, $out] = $this->v1('comment-rules');

        $this->assertSame(0, $code, $out);
        $this->assertSame($before, $this->snapshot() + ['comment_rules' => CommentRule::count()]);
        $this->assertSame([1 => 'IMPORT', 2 => 'IMPORT', 3 => 'IMPORT', 4 => 'RANGE_DIFFERS', 5 => 'LABEL_NOT_IN_SCALE', 6 => 'TEMPLATE_TOKENS', 7 => 'TEMPLATE_TOKENS',
            8 => 'TEMPLATE_INVALID', 9 => 'IMPORT', 10 => 'DUPLICATE_SCALE_LABEL', 11 => 'STAGE_NO_SCALE', 12 => 'TEMPLATE_INVALID'], $this->kinds());
        $this->assertStringContainsString('ROWS 12', $out);
        $this->assertStringContainsString('stage:igcse: ', $out);
    }

    public function test_neither_the_output_nor_the_review_file_holds_the_wording(): void
    {
        $this->world();
        [, $out] = $this->v1('comment-rules');

        foreach ([$out, $this->csv(), (string) file_get_contents($this->reviewDir.'/summary-v1-comment-rules-dry.txt')] as $text) {
            $this->assertStringNotContainsString('SENTINEL', $text);
            $this->assertStringNotContainsString('second wording', $text);
            $this->assertStringNotContainsString('<b>', $text);
            foreach (LegacyFixture::PII as $pii) {
                $this->assertStringNotContainsString($pii, $text);
            }
        }
        $this->assertStringStartsWith('# plan-hash=', $this->csv());
        $this->assertStringContainsString('kind,key,legacy_id,name,email,proposal,flags,decision', $this->csv());
    }

    public function test_apply_needs_a_signed_file_and_a_stale_one_is_refused(): void
    {
        $this->world();
        $this->v1('comment-rules');
        [$code, $out] = $this->v1('comment-rules', true);
        $this->assertSame(1, $code);
        $this->assertStringContainsString('REFUSED SIGNOFF_REQUIRED', $out);

        $signed = $this->sign(self::FILE, ['IMPORT' => 'import', 'RANGE_DIFFERS' => 'skip']);
        $this->rule(13, 2, 90, 100, 'A*'); // the source changed after the file was written
        [, $out] = $this->v1('comment-rules', true, ['--sign-off' => $signed]);
        $this->assertStringContainsString('REFUSED SIGNOFF_STALE', $out);
        $this->assertSame(0, CommentRule::count());
    }

    public function test_a_signed_apply_writes_only_the_signed_rows_and_keeps_inactive_ones_inactive(): void
    {
        $this->world();
        $signed = $this->signed();

        [$code, $out] = $this->v1('comment-rules', true, ['--sign-off' => $signed]);

        $this->assertSame(0, $code, $out);
        $this->assertSame(4, CommentRule::count());
        $this->assertStringContainsString('IMPORTED 4', $out);
        $this->assertStringContainsString('INACTIVE_IMPORTED 1', $out);
        $this->assertStringNotContainsString('SENTINEL', $out);
        $igcse = GradeScale::where('name', 'IGCSE')->firstOrFail();
        $rule = CommentRule::where(['grade_scale_id' => $igcse->id, 'grade_label' => 'B'])->firstOrFail();
        $this->assertSame(self::WORDS, $rule->template_text);
        $this->assertTrue($rule->is_active);
        $this->assertSame($this->actor->id, $rule->created_by);
        $e = CommentRule::where('grade_label', 'E')->firstOrFail();
        $this->assertFalse($e->is_active);
        $this->assertSame(4, DB::table('legacy_id_map')->where('source', 'v1')->where('entity', 'comment_rule')->count());
        // The duplicate pair: the lower v1 id got the slot, the other was never written.
        $lower = GradeScale::where('name', 'Lower Secondary')->firstOrFail();
        $this->assertSame(self::WORDS, CommentRule::where(['grade_scale_id' => $lower->id, 'grade_label' => 'B'])->firstOrFail()->template_text);
        $audit = AuditEvent::where('action', 'legacy.comment_rules_imported')->get();
        $this->assertNotEmpty($audit);
        $this->assertStringNotContainsString('SENTINEL', $audit->toJson());
    }

    public function test_a_second_apply_changes_nothing_and_never_touches_an_admin_edit(): void
    {
        $this->world();
        $signed = $this->signed();
        $this->v1('comment-rules', true, ['--sign-off' => $signed]);

        $rule = CommentRule::where('grade_label', 'A')->firstOrFail();
        DB::table('comment_rules')->where('id', $rule->id)->update(['template_text' => 'Edited by an administrator', 'updated_at' => '2020-01-02 03:04:05']);
        $before = $this->snapshot() + ['rules' => CommentRule::count(), 'rows' => DB::table('comment_rules')->orderBy('id')->get()->toJson(), 'map' => DB::table('legacy_id_map')->orderBy('id')->get()->toJson()];

        [$code, $out] = $this->v1('comment-rules', true, ['--sign-off' => $signed]);

        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('ALREADY_IMPORTED 4', $out);
        $this->assertStringNotContainsString('IMPORTED 4', str_replace('ALREADY_IMPORTED', '', $out));
        $after = $this->snapshot() + ['rules' => CommentRule::count(), 'rows' => DB::table('comment_rules')->orderBy('id')->get()->toJson(), 'map' => DB::table('legacy_id_map')->orderBy('id')->get()->toJson()];
        $this->assertSame($before, $after);
        $this->assertSame('2020-01-02 03:04:05', DB::table('comment_rules')->where('id', $rule->id)->value('updated_at'));
    }

    public function test_a_rule_an_administrator_already_typed_is_never_overwritten(): void
    {
        $this->world();
        $igcse = GradeScale::where('name', 'IGCSE')->firstOrFail();
        CommentRule::create(['grade_scale_id' => $igcse->id, 'grade_label' => 'B', 'template_text' => 'Typed by an administrator', 'is_active' => true]);
        $signed = $this->signed();

        [, $out] = $this->v1('comment-rules', true, ['--sign-off' => $signed]);

        $this->assertStringContainsString('V2_RULE_EXISTS 1', $out);
        $this->assertSame('Typed by an administrator', CommentRule::where(['grade_scale_id' => $igcse->id, 'grade_label' => 'B'])->value('template_text'));
        $this->assertSame(4, CommentRule::count()); // 3 imported + the one typed
    }

    public function test_a_range_that_differs_is_imported_only_when_signed_import(): void
    {
        $this->world();
        $signed = $this->signed(['IMPORT' => 'import', 'RANGE_DIFFERS' => 'import']);

        [$code, $out] = $this->v1('comment-rules', true, ['--sign-off' => $signed]);

        $this->assertSame(0, $code, $out);
        $igcse = GradeScale::where('name', 'IGCSE')->firstOrFail();
        $this->assertTrue(CommentRule::where(['grade_scale_id' => $igcse->id, 'grade_label' => 'C'])->exists());
        $this->assertSame(5, CommentRule::count());
    }

    public function test_a_sign_off_cannot_import_a_held_row(): void
    {
        $this->world();
        foreach (['STAGE_NO_SCALE', 'LABEL_NOT_IN_SCALE', 'TEMPLATE_TOKENS', 'TEMPLATE_INVALID', 'DUPLICATE_SCALE_LABEL'] as $kind) {
            $this->v1('comment-rules');
            $signed = $this->sign(self::FILE, ['IMPORT' => 'import', 'RANGE_DIFFERS' => 'skip', $kind => 'import']);

            [$code, $out] = $this->v1('comment-rules', true, ['--sign-off' => $signed]);

            $this->assertSame(1, $code, $kind);
            $this->assertStringContainsString('REFUSED SIGNOFF_NOT_ALLOWED', $out, $kind);
            $this->assertStringContainsString('types the wording on the comment rules screen', $out, 'the report says an administrator types the wording');
            $this->assertSame(0, CommentRule::count(), $kind);
        }
    }

    public function test_every_importable_row_needs_an_explicit_decision(): void
    {
        $this->world();
        $signed = $this->signed(['RANGE_DIFFERS' => 'skip']); // IMPORT rows left blank

        [$code, $out] = $this->v1('comment-rules', true, ['--sign-off' => $signed]);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('REFUSED SIGNOFF_INCOMPLETE IMPORT', $out);
        $this->assertSame(0, CommentRule::count());
    }

    public function test_a_skip_writes_nothing_for_that_row(): void
    {
        $this->world();
        $signed = $this->signed(['rule-1' => 'skip', 'IMPORT' => 'import', 'RANGE_DIFFERS' => 'skip']);

        [, $out] = $this->v1('comment-rules', true, ['--sign-off' => $signed]);

        $this->assertStringContainsString('SKIPPED_BY_SIGN_OFF 2', $out); // rule 1 and the skipped RANGE_DIFFERS row
        $this->assertSame(3, CommentRule::count());
    }

    public function test_two_grade_scales_in_use_hold_the_stage_as_ambiguous(): void
    {
        $this->rule(1, 2, 70, 79.99, 'B');
        $this->rule(2, 1, 66, 80, 'B');
        $igcse = GradeScale::where('name', 'IGCSE')->firstOrFail();
        $second = GradeScale::create(['section_id' => $igcse->section_id, 'name' => 'IGCSE', 'version' => 2]);
        $scheme = AssessmentScheme::where('section_id', $igcse->section_id)->firstOrFail();
        SchemeVersion::create(['assessment_scheme_id' => $scheme->id, 'version' => 99, 'grade_scale_id' => $second->id, 'rounding_steps' => [], 'window_rule' => 'none']);

        [, $out] = $this->v1('comment-rules');

        $this->assertSame([1 => 'SCALE_VERSION_AMBIGUOUS', 2 => 'IMPORT'], $this->kinds());
        $this->assertStringContainsString('SCALE_VERSION_AMBIGUOUS 1', $out);
    }

    public function test_the_guard_refuses_the_fake_databases_and_a_missing_confirmation(): void
    {
        $this->world();
        config(['legacy.denied_targets' => [strtolower(TargetGuard::connectedDatabase())]]);
        [$code, $out] = $this->v1('comment-rules');
        $this->assertSame(1, $code);
        $this->assertStringContainsString('REFUSED TARGET_NOT_ALLOWED', $out);

        config(['legacy.denied_targets' => []]);
        [, $out] = $this->v1('comment-rules', false, ['--confirm-target' => '']);
        $this->assertStringContainsString('REFUSED CONFIRM_TARGET_MISSING', $out);
        $out = new BufferedOutput;
        Artisan::call('legacy:import-v1', ['--step' => 'comment-rules', '--actor' => $this->actor->email, '--confirm-target' => 'amis_v2_real', '--review-dir' => $this->reviewDir], $out);
        $this->assertStringContainsString('REFUSED CONFIRM_TARGET_MISMATCH', $out->fetch());
        $this->assertSame(0, CommentRule::count());
    }

    public function test_a_source_without_the_table_is_refused_with_a_reason(): void
    {
        Schema::connection('legacy')->dropIfExists('comment_rules');
        [$code, $out] = $this->v1('comment-rules');
        $this->assertSame(1, $code);
        $this->assertStringContainsString('REFUSED NO_COMMENT_RULES_TABLE_IN_V1', $out);
    }

    public function test_the_map_checksum_notices_a_change_at_the_source_and_leaves_the_rule(): void
    {
        $this->world();
        $signed = $this->signed();
        $this->v1('comment-rules', true, ['--sign-off' => $signed]);
        DB::connection('legacy')->table('comment_rules')->where('id', 1)->update(['template_text' => 'Changed in v1 afterwards']);

        [, $out] = $this->v1('comment-rules', true, ['--sign-off' => $signed]);

        $this->assertStringContainsString('CHANGED_AT_SOURCE 1', $out);
        $this->assertSame(self::WORDS, CommentRule::where('grade_label', 'B')->whereHas('gradeScale', fn ($q) => $q->where('name', 'IGCSE'))->value('template_text'));
        $this->assertNotNull((new IdMap('v1'))->newId('comment_rule', '1'));
    }
}
