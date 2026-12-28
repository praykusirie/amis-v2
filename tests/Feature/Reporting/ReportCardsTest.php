<?php

namespace Tests\Feature\Reporting;

use App\Models\User;
use App\Modules\Assessment\Models\ReportComment;
use App\Modules\Assessment\Models\ResultRelease;
use App\Modules\Assessment\Services\ResolveTermScheme;
use App\Modules\Attendance\Models\ReportAttendance;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Subject;
use App\Modules\Reporting\Actions\GenerateReportCardAction;
use App\Modules\Reporting\Actions\StoreReportAssetAction;
use App\Modules\Reporting\Jobs\RenderReportCardJob;
use App\Modules\Reporting\Models\ReportAsset;
use App\Modules\Reporting\Models\ReportCard;
use App\Modules\Reporting\Models\ReportTemplate;
use App\Modules\Reporting\Support\CardDataBuilder;
use App\Modules\Reporting\Support\CardException;
use App\Modules\Reporting\Support\CardPdf;
use Database\Seeders\ReportingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ReportsWorld;
use Tests\TestCase;

/** 4b2: card data, the hash, the PDF and the preview (R6-R8, R12-R15, R17, R18). */
class ReportCardsTest extends TestCase
{
    use RefreshDatabase;
    use ReportsWorld;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    private const SECRET = 'Zuberi Quentin Mwangi';

    private const COMMENT = 'Secretcomment about the term.';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        $this->openCards();
        $this->seed(ReportingSeeder::class);
        Storage::fake('private');
        CardPdf::$gdLoaded = null;
        $this->admin = $this->makeUser('admin');
    }

    protected function tearDown(): void
    {
        CardPdf::$gdLoaded = null;
        parent::tearDown();
    }

    private function needGd(): void
    {
        if (! extension_loaded('gd')) {
            $this->markTestSkipped('ext-gd is not loaded on this PHP; run with -d extension=gd.');
        }
    }

    /** A released IGCSE term for a Year 10 pupil with $n subjects, every mark 80 except a blank MidTerm in the first subject. */
    private function secondaryCard(int $n = 9, bool $released = true): array
    {
        $this->term->update(['status' => 'closed']);
        app(ResolveTermScheme::class)->createForTerm($this->term, 'test');
        $class = $this->classOf('Year 10');
        $student = $this->enrolStudent($class);
        $student->update(['first_name' => 'Zuberi Quentin', 'last_name' => 'Mwangi', 'gender' => 'M']);
        ReportComment::create(['student_id' => $student->id, 'level_term_id' => $this->term->id, 'class_teacher_notes' => self::COMMENT]);
        foreach (range(1, $n) as $i) {
            $subject = $this->makeSubject("Subject {$i}");
            if ($released) {
                $this->freeze($student, $subject, [
                    'final' => 60 + $i, 'card_value' => 60 + $i, 'grade' => 'C', 'descriptor' => null, 'absent' => [], 'groups' => ['classwork' => 80],
                    'scores' => ['cl1' => 80, 'cl2' => 80, 'cl3' => 80, 'endterm' => 80] + ($i === 1 ? [] : ['midterm' => 80]),
                    'parts' => ['classwork' => 20, 'midterm' => 0, 'endterm' => 40],
                ]);
            } else {
                $this->allMarks($student, $subject, 80);
            }
        }
        if ($released) {
            $this->release();
        }

        return [$student, $class];
    }

    private function generate(Student $student, ?User $by = null): ReportCard
    {
        return app(GenerateReportCardAction::class)->execute($by ?? $this->admin, $student, $this->term);
    }

    private function png(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('a.png', base64_decode(self::PNG));
    }

    private function pages(string $pdf): int
    {
        return preg_match_all('#/Type\s*/Page[^s]#', $pdf);
    }

    public function test_the_secondary_payload_prints_the_scheme_weights_scale_and_blanks(): void
    {
        [$student] = $this->secondaryCard(9);
        $card = $this->generate($student);
        $d = $card->payload;

        $this->assertSame('secondary', $d['template']['key']);
        $this->assertFalse($card->provisional);
        $this->assertSame('Grading Criteria: Class Work 25% | MidTerm 25% | EndTerm 50%', $d['body']['criteria']);
        $this->assertSame(['classwork', 'midterm', 'endterm'], array_column($d['body']['parts'], 'key'));
        $this->assertSame([25, 25, 50], array_column($d['body']['parts'], 'weight'));
        $this->assertSame(['A*', 'A', 'B', 'C', 'D', 'E', 'F', 'G', 'U'], array_column($d['body']['bands'], 'label'));
        $this->assertSame([90, 100], [$d['body']['bands'][0]['min'], $d['body']['bands'][0]['max']]);
        $this->assertCount(9, $d['body']['rows']);
        $first = collect($d['body']['rows'])->firstWhere('subject', 'Subject 1');
        $this->assertNull($first['parts']['midterm']);
        $this->assertSame(61, $first['average']);
        $this->assertArrayNotHasKey('overall', $d['body']);
        $this->assertArrayNotHasKey('average', $d);
        $this->assertSame(['days_of_school' => null, 'days_absent' => null], $d['attendance']);
        $this->assertNull($d['homeroom']);
        $this->assertSame('Secretcomment about the term.', $d['comment']['text']);
        $this->assertSame('IGCSE Progress Report', $d['footer']);
        $this->assertSame('Truth Above All', $d['school']['motto']);
    }

    public function test_attendance_comes_only_from_report_attendance_and_zero_is_not_blank(): void
    {
        [$student] = $this->secondaryCard(2);
        ReportAttendance::factory()->create(['student_id' => $student->id, 'term_id' => $this->term->term_id, 'days_of_school' => 61, 'days_absent' => 0]);

        $d = $this->generate($student)->payload;

        $this->assertSame(['days_of_school' => 61, 'days_absent' => 0], $d['attendance']);
    }

    public function test_primary_and_early_years_cards_print_no_attendance_and_no_overall_number(): void
    {
        $primary = $this->primaryTerm();
        $nursery = $this->enrolStudent($this->classOf('Nursery', null));
        $senior = $this->enrolStudent($this->classOf('Senior', 'A'));
        $year1 = $this->enrolStudent($this->classOf('Year 1'));
        $year4 = $this->enrolStudent($this->classOf('Year 4'));
        app(ResolveTermScheme::class)->createForTerm($primary, 'test');

        $keys = [];
        foreach ([$nursery, $senior, $year1, $year4] as $s) {
            $card = app(GenerateReportCardAction::class)->execute($this->admin, $s, $primary);
            $keys[] = $card->payload['template']['key'];
            $this->assertArrayNotHasKey('attendance', $card->payload);
            $this->assertTrue($card->provisional);
        }
        $this->assertSame(['ey_skill3', 'ey_skill4', 'primary_y1_2', 'primary_y3_6'], $keys);
    }

    public function test_primary_rows_follow_the_printed_order_and_a_subject_without_a_result_is_an_empty_row_never_zero(): void
    {
        $primary = $this->primaryTerm();
        $year4 = $this->enrolStudent($this->classOf('Year 4'));
        app(ResolveTermScheme::class)->createForTerm($primary, 'test');
        $d = app(GenerateReportCardAction::class)->execute($this->admin, $year4, $primary)->payload;

        $this->assertSame(['Mathematics', 'English', 'Science', 'French', 'Computing', 'Global Perspectives', 'Swahili'], array_column($d['body']['rows'], 'subject'));
        $this->assertSame([null], array_unique(array_column($d['body']['rows'], 'cells')));
        $this->assertSame(['Music', 'Art', 'PE'], array_column($d['body']['cpa'], 'subject'));
        $this->assertCount(3, $d['body']['cpa'][0]['criteria']);
        $this->assertNull($d['body']['cpa'][0]['criteria'][0]['rating']);
    }

    public function test_early_years_skills_come_in_groups_with_empty_ratings(): void
    {
        $primary = $this->primaryTerm();
        $nursery = $this->enrolStudent($this->classOf('Nursery', null));
        $junior = $this->enrolStudent($this->classOf('Junior', null));
        app(ResolveTermScheme::class)->createForTerm($primary, 'test');

        $n = app(GenerateReportCardAction::class)->execute($this->admin, $nursery, $primary)->payload['body'];
        $j = app(GenerateReportCardAction::class)->execute($this->admin, $junior, $primary)->payload['body'];

        $this->assertSame(20, collect($n['categories'])->sum(fn ($c) => count($c['skills'])));
        $this->assertCount(5, $n['categories']);
        $this->assertSame(['Emerging', 'Developing', 'Secure'], array_column($n['scale'], 'label'));
        $this->assertSame(23, collect($j['categories'])->sum(fn ($c) => count($c['skills'])));
        $this->assertSame(['Exceeding Expectations', 'Meeting Expectations', 'Developing', 'Emerging'], array_column($j['scale'], 'label'));
        $this->assertNull(collect($n['categories'][0]['skills'])->first()['rating']);
    }

    public function test_a_released_section_renders_frozen_results_only_and_an_unreleased_one_is_a_draft(): void
    {
        [$student] = $this->secondaryCard(3, released: false);
        $draft = $this->generate($student);
        $this->assertTrue($draft->provisional);
        $this->assertFalse($draft->isApprovable());
        $this->assertSame(3, count($draft->payload['body']['rows']));

        // Release: snapshots now exist for only one subject, and the card must show only that, never a recompute.
        $subject = Subject::where('name', 'Subject 1')->first();
        $this->freeze($student, $subject, ['final' => 50, 'card_value' => 50, 'grade' => 'D', 'descriptor' => null, 'absent' => [], 'groups' => ['classwork' => 50], 'scores' => ['cl1' => 50, 'midterm' => 50, 'endterm' => 50], 'parts' => ['classwork' => 12, 'midterm' => 12, 'endterm' => 25]]);
        $this->release();
        $final = $this->generate($student);
        $this->assertFalse($final->provisional);
        $this->assertSame(2, $final->version);
        $rows = collect($final->payload['body']['rows']);
        $this->assertSame(50, $rows->firstWhere('subject', 'Subject 1')['average']);
        // Subject 2 has live marks but no snapshot: a released card never recomputes it, so it is not printed.
        $this->assertNull($rows->firstWhere('subject', 'Subject 2'));
        $this->assertCount(1, $rows);
    }

    public function test_the_draft_watermark_is_on_a_provisional_card_and_never_on_a_frozen_one(): void
    {
        [$student] = $this->secondaryCard(2, released: false);
        $draft = $this->generate($student);
        $this->assertStringContainsString('DRAFT', view($draft->template->view, ['d' => $draft->payload, 'img' => [], 'printedOn' => 'x', 'px' => 10])->render());

        $this->release();
        $frozen = $this->generate($student);
        $this->assertFalse($frozen->provisional);
        $this->assertStringNotContainsString('DRAFT', view($frozen->template->view, ['d' => $frozen->payload, 'img' => [], 'printedOn' => 'x', 'px' => 10])->render());
    }

    public function test_a_release_still_freezing_refuses_with_a_clear_code(): void
    {
        [$student] = $this->secondaryCard(2, released: false);
        ResultRelease::factory()->freezing()->create(['level_term_id' => $this->term->id, 'section_id' => Section::where('code', 'igcse')->value('id')]);

        $this->expectExceptionMessage('being released');
        $this->generate($student);
    }

    public function test_the_job_draws_a_one_page_pdf_for_each_layout_and_stores_it_privately(): void
    {
        [$student] = $this->secondaryCard(9);
        $card = $this->generate($student)->fresh();

        $this->assertSame('ready', $card->render_state);
        $this->assertMatchesRegularExpression('#^report-cards/[0-9a-f-]{36}\.pdf$#', $card->pdf_path);
        $bytes = Storage::disk('private')->get($card->pdf_path);
        $this->assertStringStartsWith('%PDF', $bytes);
        $this->assertSame(1, $this->pages($bytes));

        $primary = $this->primaryTerm();
        app(ResolveTermScheme::class)->createForTerm($primary, 'test');
        foreach (['Nursery' => null, 'Junior' => null, 'Year 1' => 'A', 'Year 4' => 'A'] as $yg => $stream) {
            $p = app(GenerateReportCardAction::class)->execute($this->admin, $this->enrolStudent($this->classOf($yg, $stream)), $primary)->fresh();
            $this->assertSame('ready', $p->render_state, $yg);
            $this->assertStringStartsWith('%PDF', Storage::disk('private')->get($p->pdf_path));
        }
    }

    public function test_a_card_with_too_many_subjects_fails_loudly_and_never_spans_two_pages(): void
    {
        [$student] = $this->secondaryCard(70);
        $card = $this->generate($student)->fresh();

        $this->assertSame(['failed', 'too_long'], [$card->render_state, $card->failure_code]);
        $this->assertNull($card->pdf_path);
        $this->assertSame([], Storage::disk('private')->allFiles('report-cards'));
    }

    public function test_missing_gd_gives_a_clear_failure_and_no_pdf_when_images_are_used(): void
    {
        [$student] = $this->secondaryCard(2);
        app(StoreReportAssetAction::class)->execute($this->admin, 'logo', $this->png());
        CardPdf::$gdLoaded = false;

        $card = $this->generate($student)->fresh();

        $this->assertSame(['failed', 'gd_missing'], [$card->render_state, $card->failure_code]);
        $this->assertNull($card->pdf_path);
        $this->assertSame([], Storage::disk('private')->allFiles('report-cards'));
        $this->assertStringContainsString('gd extension', CardException::MESSAGES['gd_missing']);
    }

    public function test_an_image_with_gd_is_placed_and_a_changed_image_after_preparing_fails_with_asset_changed(): void
    {
        $this->needGd();
        [$student] = $this->secondaryCard(2);
        app(StoreReportAssetAction::class)->execute($this->admin, 'logo', $this->png());
        $card = $this->generate($student)->fresh();
        $this->assertSame('ready', $card->render_state);

        // The image is replaced between preparing and drawing: the card must not print the other bytes.
        $stale = ReportCard::factory()->create(['student_id' => $student->id, 'level_term_id' => $this->term->id, 'template_id' => $card->template_id, 'version' => 9, 'payload' => $card->payload, 'data_hash' => 'x']);
        Storage::disk('private')->put(ReportAsset::where('slot', 'logo')->value('path'), 'different bytes');
        (new RenderReportCardJob($stale->id))->handle(app(CardPdf::class));
        $this->assertSame(['failed', 'asset_changed'], [$stale->fresh()->render_state, $stale->fresh()->failure_code]);
    }

    public function test_the_same_data_is_the_same_version_and_the_print_date_is_not_part_of_the_hash(): void
    {
        [$student] = $this->secondaryCard(2);
        $a = $this->generate($student);
        $this->travel(2)->days();
        $b = $this->generate($student);

        $this->assertSame($a->id, $b->id);
        $this->assertSame(1, ReportCard::where('student_id', $student->id)->count());
    }

    public function test_the_hash_changes_when_a_signature_a_head_name_the_motto_the_template_or_the_footer_changes(): void
    {
        [$student] = $this->secondaryCard(2);
        $hash = fn () => $this->generate($student)->data_hash;
        $versions = fn () => ReportCard::where('student_id', $student->id)->count();
        $base = $hash();
        $this->assertSame(1, $versions());

        // A head signature image (new bytes).
        app(StoreReportAssetAction::class)->execute($this->admin, 'secondary_head_signature', $this->png());
        $afterSignature = $hash();
        $this->assertNotSame($base, $afterSignature);
        app(StoreReportAssetAction::class)->execute($this->admin, 'secondary_head_signature', UploadedFile::fake()->createWithContent('b.jpg', base64_decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=')));
        $afterReplace = $hash();
        $this->assertNotSame($afterSignature, $afterReplace);

        // The homeroom teacher's own signature.
        $teacher = $this->makeUser('homeroom_teacher', 'igcse');
        $this->makeHomeroom($teacher, $this->classOf('Year 10'));
        $withTeacher = $hash();
        $this->assertNotSame($afterReplace, $withTeacher);
        app(StoreReportAssetAction::class)->execute($teacher, 'signature', $this->png());
        $afterTeacherSig = $hash();
        $this->assertNotSame($withTeacher, $afterTeacherSig);

        // A printed head name, then the motto.
        Setting::where('key', 'reports.secondary_head_name')->update(['value' => 'Mr. Changed']);
        $afterName = $hash();
        $this->assertNotSame($afterTeacherSig, $afterName);
        Setting::where('key', 'reports.school_motto')->update(['value' => 'Another motto']);
        $afterMotto = $hash();
        $this->assertNotSame($afterName, $afterMotto);

        // The template version, then the footer text (the section name).
        ReportTemplate::where('key', 'secondary')->increment('version');
        $afterTemplate = $hash();
        $this->assertNotSame($afterMotto, $afterTemplate);
        Section::where('code', 'igcse')->update(['name' => 'IGCSE Renamed']);
        $afterFooter = $hash();
        $this->assertNotSame($afterTemplate, $afterFooter);

        $this->assertSame(9, $versions());
        $this->assertSame($afterFooter, $hash());
        $this->assertSame(9, $versions());
        $this->assertSame('IGCSE Renamed Progress Report', ReportCard::where('student_id', $student->id)->orderByDesc('version')->first()->payload['footer']);
    }

    public function test_the_audit_row_holds_ids_only_and_the_payload_is_never_serialised(): void
    {
        [$student] = $this->secondaryCard(2);
        $card = $this->generate($student);

        $log = json_encode(AuditEvent::where('action', 'report_card.generated')->firstOrFail()->toArray());
        foreach ([self::SECRET, 'Zuberi', 'Mwangi', self::COMMENT, 'Subject 1', '"80"'] as $needle) {
            $this->assertStringNotContainsString($needle, $log);
        }
        $this->assertStringNotContainsString('Mwangi', json_encode($card->fresh()->toArray()));
        $this->assertStringNotContainsString('Mwangi', json_encode($card->fresh()));
    }

    public function test_the_card_text_is_escaped(): void
    {
        [$student] = $this->secondaryCard(1);
        $student->update(['first_name' => '<script>alert(1)</script>', 'last_name' => 'O"Neil']);
        ReportComment::where('student_id', $student->id)->update(['class_teacher_notes' => '<b>bold</b> & more']);
        $card = $this->generate($student);

        $html = view($card->template->view, ['d' => $card->payload, 'img' => [], 'printedOn' => 'x', 'px' => 10])->render();
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('<b>bold</b>', $html);
        $this->assertStringContainsString('&lt;b&gt;bold&lt;/b&gt; &amp; more', $html);
    }

    public function test_the_builder_reads_a_released_term_without_recomputing(): void
    {
        [$student] = $this->secondaryCard(1);
        $this->score($student, Subject::where('name', 'Subject 1')->first(), 'cl1', 10);
        $payload = app(CardDataBuilder::class)->build($student, $this->term, ReportTemplate::where('key', 'secondary')->first(), false);

        $this->assertSame(61, $payload['body']['rows'][0]['average']);
    }

    public function test_the_job_is_safe_to_run_twice_and_a_ready_card_is_left_alone(): void
    {
        [$student] = $this->secondaryCard(2);
        $card = $this->generate($student)->fresh();
        $path = $card->pdf_path;
        (new RenderReportCardJob($card->id))->handle(app(CardPdf::class));

        $this->assertSame($path, $card->fresh()->pdf_path);
        $this->assertCount(1, Storage::disk('private')->allFiles('report-cards'));
    }

    public function test_the_preview_follows_scope_and_permissions(): void
    {
        [$student, $class] = $this->secondaryCard(2);
        $term = $this->term->term_id;
        $homeroom = $this->makeUser('homeroom_teacher', 'igcse');
        $this->makeHomeroom($homeroom, $class);
        $otherHomeroom = $this->makeUser('homeroom_teacher', 'igcse');
        $this->makeHomeroom($otherHomeroom, $this->classOf('Year 11'));
        $subjectTeacher = $this->makeUser('subject_teacher', 'igcse');

        // Even with the permission granted directly, a subject teacher sees a slice of the class, never the whole card.
        $granted = $this->makeUser('subject_teacher', 'igcse');
        $granted->givePermissionTo('reports.generate');
        $this->assignTeacher($granted, $class, $this->makeSubject('Subject 1'));
        $this->actingAs($granted)->post('/reports/cards', ['student_id' => $student->id, 'term_id' => $term])->assertForbidden();

        $this->actingAs($subjectTeacher)->get('/reports/cards')->assertForbidden();
        $this->actingAs($subjectTeacher)->post('/reports/cards', ['student_id' => $student->id, 'term_id' => $term])->assertForbidden();
        $this->actingAs($otherHomeroom)->post('/reports/cards', ['student_id' => $student->id, 'term_id' => $term])->assertForbidden();
        $this->actingAs($otherHomeroom)->get("/reports/cards?class_id={$class->id}&term_id={$term}&student_id={$student->id}")->assertOk()
            ->assertInertia(fn ($p) => $p->where('students', []));

        $this->actingAs($homeroom)->post('/reports/cards', ['student_id' => $student->id, 'term_id' => $term])
            ->assertRedirect()->assertSessionHasNoErrors();
        $card = ReportCard::where('student_id', $student->id)->firstOrFail();
        $this->actingAs($homeroom)->get("/reports/cards?class_id={$class->id}&term_id={$term}&student_id={$student->id}")->assertOk()
            ->assertInertia(fn ($p) => $p->where('card.state', 'ready')->where('card.provisional', false)->has('students', 1));
        $this->actingAs($homeroom)->get("/reports/cards/{$card->id}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($otherHomeroom)->get("/reports/cards/{$card->id}/pdf")->assertForbidden();
        $this->actingAs($subjectTeacher)->get("/reports/cards/{$card->id}/pdf")->assertForbidden();
    }

    public function test_a_failed_card_shows_its_plain_problem_and_has_no_pdf(): void
    {
        [$student, $class] = $this->secondaryCard(2);
        app(StoreReportAssetAction::class)->execute($this->admin, 'logo', $this->png());
        CardPdf::$gdLoaded = false;
        $this->actingAs($this->admin)->post('/reports/cards', ['student_id' => $student->id, 'term_id' => $this->term->term_id])->assertRedirect();
        $card = ReportCard::firstOrFail();

        $this->actingAs($this->admin)->get("/reports/cards?class_id={$class->id}&term_id={$this->term->term_id}&student_id={$student->id}")
            ->assertInertia(fn ($p) => $p->where('card.state', 'failed')->where('card.problem', fn ($m) => str_contains($m, 'gd extension')));
        $this->actingAs($this->admin)->get("/reports/cards/{$card->id}/pdf")->assertNotFound();
    }

    public function test_an_unknown_pupil_or_term_is_a_validation_error_not_a_crash(): void
    {
        $this->actingAs($this->admin)->post('/reports/cards', ['student_id' => 99999, 'term_id' => 99999])->assertSessionHasErrors(['student_id', 'term_id']);
    }

    public function test_an_unenrolled_pupil_is_refused_cleanly(): void
    {
        $student = Student::factory()->create();
        $this->actingAs($this->admin)->post('/reports/cards', ['student_id' => $student->id, 'term_id' => $this->term->term_id])->assertForbidden();
        $this->assertSame(0, ReportCard::count());
    }

    public function test_each_layout_prints_the_comment_label_of_the_real_card(): void
    {
        $labels = ReportTemplate::pluck('config', 'key')->map(fn ($c) => $c['comment_label']);

        $this->assertSame([
            'ey_skill3' => "Teacher's Overall Remarks",
            'ey_skill4' => "Teacher's Overall Remarks",
            'primary_y1_2' => 'Overall progress',
            'primary_y3_6' => 'Overall progress',
            'secondary' => 'Overall progress Comment',
        ], $labels->all());
    }
}
