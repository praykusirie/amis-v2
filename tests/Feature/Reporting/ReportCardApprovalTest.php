<?php

namespace Tests\Feature\Reporting;

use App\Models\User;
use App\Modules\Assessment\Models\ReportComment;
use App\Modules\Assessment\Models\ResultRelease;
use App\Modules\Assessment\Services\ResolveTermScheme;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Student;
use App\Modules\Reporting\Actions\ApproveReportCardsAction;
use App\Modules\Reporting\Actions\GenerateReportCardAction;
use App\Modules\Reporting\Actions\PublishReportCardsAction;
use App\Modules\Reporting\Actions\ReverseReportCardsAction;
use App\Modules\Reporting\Actions\SetReportCardTermAction;
use App\Modules\Reporting\Jobs\RenderReportCardJob;
use App\Modules\Reporting\Models\ReportCard;
use App\Modules\Reporting\Models\ReportCardTerm;
use App\Modules\Reporting\Support\CardDataBuilder;
use App\Modules\Reporting\Support\CardException;
use Database\Seeders\ReportingSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\SendQueuedMailable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\ReportsWorld;
use Tests\TestCase;

/** 4d-R1 to R8 and R13 (staff side): approve, stale approval, publish, unpublish, withdraw, access, audit. Cards are prepared by the real action; only the PDF render is faked. */
class ReportCardApprovalTest extends TestCase
{
    use RefreshDatabase;
    use ReportsWorld;

    private const CANARY = 'Zuberi Canary Quentin';

    private User $admin;

    private SchoolClass $class;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        $this->seed(ReportingSeeder::class);
        Storage::fake('private');
        Queue::fake();
        Mail::fake();
        $this->openCards();
        $this->term->update(['status' => 'closed']);
        app(ResolveTermScheme::class)->createForTerm($this->term, 'test');
        $this->admin = $this->makeUser('admin');
        $this->class = $this->classOf('Year 10');
    }

    /** A pupil with one released subject and (by default) a class comment. */
    private function pupil(bool $comment = true, string $name = 'Pupil'): Student
    {
        $student = $this->enrolStudent($this->class);
        $student->update(['first_name' => $name, 'last_name' => "T{$student->id}"]);
        $subject = $this->makeSubject('Physics');
        $this->freeze($student, $subject, [
            'final' => 71, 'card_value' => 71, 'grade' => 'B', 'descriptor' => null, 'absent' => [], 'groups' => ['classwork' => 80],
            'scores' => ['cl1' => 80, 'cl2' => 80, 'cl3' => 80, 'midterm' => 80, 'endterm' => 80], 'parts' => ['classwork' => 20, 'midterm' => 20, 'endterm' => 40],
        ]);
        if ($comment) {
            ReportComment::create(['student_id' => $student->id, 'level_term_id' => $this->term->id, 'class_teacher_notes' => 'Works steadily and kindly.']);
        }

        return $student;
    }

    private function releaseAll(): void
    {
        $this->release();
    }

    /** The real card for a pupil, with its PDF marked ready (no gd needed). */
    private function ready(Student $student, bool $released = true): ReportCard
    {
        if ($released && ! ResultRelease::where('level_term_id', $this->term->id)->exists()) {
            $this->releaseAll();
        }
        $card = app(GenerateReportCardAction::class)->prepare($this->admin, $student, $this->term);
        $card->update(['render_state' => 'ready', 'pdf_path' => "report-cards/{$card->uuid}.pdf"]);
        Storage::disk('private')->put($card->pdf_path, '%PDF-1.4 fake');

        return $card->fresh();
    }

    private function approve(?User $by = null, ?array $ids = null, float $budget = 20): array
    {
        return app(ApproveReportCardsAction::class)->execute($by ?? $this->admin, $this->class, $this->term, $ids, $budget);
    }

    private function publish(?User $by = null): array
    {
        return app(PublishReportCardsAction::class)->execute($by ?? $this->admin, $this->class, $this->term);
    }

    private function latest(Student $student): ReportCard
    {
        return ReportCard::where('student_id', $student->id)->where('level_term_id', $this->term->id)->orderByDesc('version')->firstOrFail();
    }

    // ---- R1: the approval gate -------------------------------------------------------------------------------------------------------------

    public function test_r1_approve_records_actor_time_version_and_keeps_the_hash(): void
    {
        $s = $this->pupil();
        $card = $this->ready($s);

        $result = $this->approve();

        $this->assertSame(['approved' => 1, 'remaining' => 0, 'skipped' => []], $result);
        $row = $card->fresh();
        $this->assertSame('approved', $row->status);
        $this->assertSame($this->admin->id, $row->approved_by);
        $this->assertNotNull($row->approved_at);
        $this->assertSame($card->data_hash, $row->data_hash);
        $event = AuditEvent::where('action', 'report_card.approved')->firstOrFail();
        $this->assertSame($row->version, $event->after_json['version']);
    }

    public function test_r1_approve_refuses_a_missing_class_comment(): void
    {
        $s = $this->pupil(comment: false);
        $card = $this->ready($s);

        $this->assertSame(['no_comment' => 1], $this->approve()['skipped']);
        $this->assertSame('draft', $card->fresh()->status);
    }

    public function test_r1_approve_refuses_a_draft_watermarked_provisional_card(): void
    {
        $s = $this->pupil();
        $card = $this->ready($s, released: false);
        $this->assertTrue($card->provisional);

        $this->assertSame(['provisional' => 1], $this->approve()['skipped']);
        $this->assertSame('draft', $card->fresh()->status);
    }

    public function test_r1_approve_refuses_a_card_that_is_not_rendered(): void
    {
        $s = $this->pupil();
        $card = $this->ready($s);
        $card->update(['render_state' => 'rendering']);

        $this->assertSame(['not_ready' => 1], $this->approve()['skipped']);
    }

    public function test_r1_approve_refuses_a_closed_term(): void
    {
        $s = $this->pupil();
        $this->ready($s);
        ReportCardTerm::query()->update(['mode' => 'closed']);

        $this->expectExceptionObject(new CardException('term_not_open'));
        $this->approve();
    }

    public function test_r1_approve_refuses_mixed_scheme_versions(): void
    {
        $s = $this->pupil();
        $card = $this->ready($s);
        // A live mark under another scheme version would make the rebuild throw mixed_versions; the card must not be approved.
        $this->mock(CardDataBuilder::class)->shouldReceive('build')->andThrow(new CardException('mixed_versions'));

        $this->assertSame(['mixed_versions' => 1], $this->approve()['skipped']);
        $this->assertSame('draft', $card->fresh()->status);
    }

    public function test_r1_a_card_whose_records_changed_is_not_approved_and_becomes_a_new_draft(): void
    {
        $s = $this->pupil();
        $card = $this->ready($s);
        ReportComment::where('student_id', $s->id)->update(['class_teacher_notes' => 'A new comment written after the card was made.']);

        $this->assertSame(['changed' => 1], $this->approve()['skipped']);
        $this->assertSame('draft', $card->fresh()->status);
        $this->assertSame(2, $this->latest($s)->version);
        $this->assertSame('draft', $this->latest($s)->status);
        Queue::assertPushed(RenderReportCardJob::class, fn ($job) => true);
    }

    public function test_r1_a_second_approve_changes_nothing(): void
    {
        $this->ready($this->pupil());
        $this->approve();

        $this->assertSame(['already_approved' => 1], $this->approve()['skipped']);
        $this->assertSame(1, AuditEvent::where('action', 'report_card.approved')->count());
    }

    public function test_r1_budget_zero_still_moves_one_pupil_and_reports_the_rest(): void
    {
        foreach (range(1, 4) as $_) {
            $this->ready($this->pupil());
        }

        $first = $this->approve(budget: 0);
        $this->assertSame(1, $first['approved']);
        $this->assertSame(3, $first['remaining']);

        $second = $this->approve(budget: 0);
        $this->assertSame(1, $second['approved']);
        $this->assertSame(2, $second['remaining']);
        $this->assertSame(2, ReportCard::where('status', 'approved')->count());
    }

    // ---- R2: who may act -------------------------------------------------------------------------------------------------------------------

    /** @return array<string, array{0: string, 1: list<string>, 2: bool}> */
    public static function actors(): array
    {
        return [
            'super_admin' => ['super_admin', [], true],
            'admin' => ['admin', [], true],
            'head of the section' => ['head_of_secondary', ['igcse'], true],
            'head of another section' => ['head_of_primary', ['primary'], false],
            'deputy inside the band' => ['deputy_upper_secondary', [], true],
            'deputy outside the band' => ['deputy_lower_secondary', [], false],
            'homeroom teacher' => ['homeroom_teacher', ['igcse'], false],
            'assistant teacher' => ['assistant_teacher', ['igcse'], false],
            'subject teacher' => ['subject_teacher', ['igcse'], false],
            'admission officer (front desk)' => ['admission_officer', [], false],
            'accountant' => ['accountant', [], false],
            'parent' => ['parent', [], false],
        ];
    }

    /** @param  list<string>  $sections */
    #[DataProvider('actors')]
    public function test_r2_only_leaders_of_the_section_approve_publish_unpublish_and_withdraw(string $role, array $sections, bool $allowed): void
    {
        $this->ready($this->pupil());
        $user = $this->makeUser($role, ...$sections);
        if (in_array($role, ['homeroom_teacher', 'assistant_teacher'], true)) {
            $this->makeHomeroom($user, $this->class, $role === 'homeroom_teacher' ? 'homeroom' : 'assistant');
        }
        if ($role === 'subject_teacher') {
            $this->assignTeacher($user, $this->class, $this->makeSubject('Physics'));
        }
        $body = ['class_id' => $this->class->id, 'term_id' => $this->term->term_id, 'reason' => 'A reason that is long enough.'];

        foreach (['approve', 'publish', 'unpublish', 'withdraw'] as $step) {
            $status = $this->actingAs($user)->post(route("reports.cards.{$step}"), $body)->status();
            $allowed ? $this->assertNotSame(403, $status, "{$role} {$step}") : $this->assertSame(403, $status, "{$role} {$step}");
        }
    }

    public function test_r2_the_head_of_another_section_changes_nothing(): void
    {
        $card = $this->ready($this->pupil());
        $this->actingAs($this->makeUser('head_of_primary', 'primary'))->post(route('reports.cards.approve'), ['class_id' => $this->class->id, 'term_id' => $this->term->term_id])->assertForbidden();

        $this->assertSame('draft', $card->fresh()->status);
        $this->assertSame(0, AuditEvent::where('action', 'report_card.approved')->count());
    }

    public function test_r2_a_head_may_approve_the_whole_section_and_a_homeroom_teacher_may_not(): void
    {
        $this->ready($this->pupil());
        $head = $this->makeUser('head_of_secondary', 'igcse', 'lower_secondary', 'a_level');
        $section = Section::where('code', 'igcse')->firstOrFail();
        $result = app(ApproveReportCardsAction::class)->executeSection($head, $section, $this->term);
        $this->assertSame(1, $result['approved']);

        $teacher = $this->makeUser('homeroom_teacher', 'igcse');
        $this->makeHomeroom($teacher, $this->class);
        $this->expectException(AuthorizationException::class);
        app(ApproveReportCardsAction::class)->executeSection($teacher, $section, $this->term);
    }

    public function test_r2_the_permission_is_required_not_only_the_role_scope(): void
    {
        $this->ready($this->pupil());
        $head = $this->makeUser('head_of_secondary', 'igcse');
        Role::findByName('head_of_secondary')->revokePermissionTo('reports.approve');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($head)->post(route('reports.cards.approve'), ['class_id' => $this->class->id, 'term_id' => $this->term->term_id])->assertForbidden();
    }

    public function test_r2_a_homeroom_teacher_granted_the_permission_still_cannot_approve(): void
    {
        $this->ready($this->pupil());
        $teacher = $this->makeUser('homeroom_teacher', 'igcse');
        $this->makeHomeroom($teacher, $this->class);
        $teacher->givePermissionTo('reports.approve');

        $this->actingAs($teacher)->post(route('reports.cards.approve'), ['class_id' => $this->class->id, 'term_id' => $this->term->term_id])->assertForbidden();
    }

    // ---- R4/R5: publish and stale ----------------------------------------------------------------------------------------------------------

    public function test_r5_publish_takes_only_approved_cards_and_sends_nothing(): void
    {
        $a = $this->pupil();
        $b = $this->pupil();
        $ca = $this->ready($a);
        $cb = $this->ready($b);
        $this->approve(ids: [$a->id]);

        $result = $this->publish();

        $this->assertSame(['published' => 1, 'skipped' => ['not_approved' => 1]], $result);
        $this->assertSame('published', $ca->fresh()->status);
        $this->assertNotNull($ca->fresh()->published_at);
        $this->assertSame('draft', $cb->fresh()->status);
        Mail::assertNothingSent();
        Queue::assertNotPushed(SendQueuedMailable::class);
    }

    public function test_r5_publish_audit_holds_ids_and_counts_only(): void
    {
        $s = $this->pupil(name: self::CANARY);
        ReportComment::where('student_id', $s->id)->update(['class_teacher_notes' => self::CANARY]);
        $this->ready($s);
        $this->approve();
        $this->publish();

        foreach (AuditEvent::whereIn('action', ['report_card.approved', 'report_card.published'])->get() as $event) {
            $this->assertStringNotContainsString('Canary', json_encode([$event->before_json, $event->after_json, $event->actor_name]) ?: '');
            $this->assertSame(['student_id', 'level_term_id', 'version'], array_keys($event->after_json));
        }
        $this->assertSame(1, AuditEvent::where('action', 'report_card.published')->count());
    }

    public function test_r4_regenerating_flags_the_published_card_and_a_new_version_is_not_published_until_approved(): void
    {
        $s = $this->pupil();
        $v1 = $this->ready($s);
        $this->approve();
        $this->publish();
        // A head may not edit the comment while locked, so the new version comes from something else printed (here: the printed comment changed by an admin path).
        ReportComment::where('student_id', $s->id)->update(['class_teacher_notes' => 'Changed behind the lock for this test.']);
        $v2 = app(GenerateReportCardAction::class)->prepare($this->admin, $s, $this->term);

        $this->assertSame(2, $v2->version);
        $this->assertNotNull($v1->fresh()->stale_at, 'the published version is flagged');
        $this->assertSame('published', $v1->fresh()->status, 'guardians keep the published version');
        $this->assertSame(['published' => 0, 'skipped' => ['not_approved' => 1]], $this->publish());
    }

    public function test_r5_an_approved_card_flagged_stale_is_not_published(): void
    {
        $s = $this->pupil();
        $card = $this->ready($s);
        $this->approve();
        ReportCard::flagStale($s->id, $this->term->id);

        $this->assertSame(['published' => 0, 'skipped' => ['stale' => 1]], $this->publish());
        $this->assertSame('approved', $card->fresh()->status);
    }

    public function test_r4_publishing_a_newer_version_supersedes_the_older_ones(): void
    {
        $s = $this->pupil();
        $v1 = $this->ready($s);
        $this->approve();
        $this->publish();
        ReportComment::where('student_id', $s->id)->update(['class_teacher_notes' => 'Second version comment text.']);
        $v2 = app(GenerateReportCardAction::class)->prepare($this->admin, $s, $this->term);
        $v2->update(['render_state' => 'ready', 'pdf_path' => "report-cards/{$v2->uuid}.pdf"]);

        $this->assertSame(1, $this->approve()['approved']);
        $this->assertSame(1, $this->publish()['published']);

        $this->assertSame('superseded', $v1->fresh()->status);
        $this->assertSame('published', $v2->fresh()->status);
    }

    public function test_r4_a_stale_published_card_can_be_approved_again_when_nothing_printed_changed(): void
    {
        $s = $this->pupil();
        $card = $this->ready($s);
        $this->approve();
        $this->publish();
        ReportCard::flagStale($s->id, $this->term->id);
        $this->assertNotNull($card->fresh()->stale_at);

        $this->assertSame(1, $this->approve()['approved']);
        $this->assertNull($card->fresh()->stale_at);
        $this->assertSame('published', $card->fresh()->status);
    }

    public function test_the_class_page_states_split_ready_approved_published_and_reapproval(): void
    {
        $pupils = [$this->pupil(), $this->pupil(), $this->pupil(), $this->pupil()];
        foreach ($pupils as $p) {
            $this->ready($p);
        }
        $this->approve(ids: [$pupils[1]->id, $pupils[2]->id, $pupils[3]->id]);
        $this->publish();
        ReportCard::flagStale($pupils[3]->id, $this->term->id);
        ReportCard::where('student_id', $pupils[2]->id)->update(['status' => 'approved']);

        $page = $this->runProp($this->admin);
        $states = collect($page['pupils'])->pluck('state')->sort()->values()->all();

        $this->assertSame(['approved', 'published', 'ready', 'reapproval'], $states);
        $this->assertSame(['approved' => 1, 'published' => 1, 'reapproval' => 1], $page['approval']);
        $this->assertSame(4, $page['counts']['ready'], 'counts keep their 4c shape');
    }

    /** The deferred `run` prop of the class page, as the screen receives it after the first paint. @return array<string, mixed> */
    private function runProp(User $user): array
    {
        $run = [];
        $this->actingAs($user)->get(route('reports.cards.index', ['class_id' => $this->class->id, 'term_id' => $this->term->term_id]))->assertOk()
            ->assertInertia(function ($p) use (&$run) {
                $p->loadDeferredProps(function ($p) use (&$run) {
                    $run = $p->toArray()['props']['run'];
                });
            });

        return $run;
    }

    public function test_ui_the_class_page_tells_the_screen_who_may_approve(): void
    {
        $head = $this->makeUser('head_of_secondary', 'igcse');
        $teacher = $this->makeUser('homeroom_teacher', 'igcse');
        $this->makeHomeroom($teacher, $this->class);

        $this->assertTrue($this->runProp($this->admin)['can_approve']);
        $this->assertTrue($this->runProp($this->admin)['can_approve_section']);
        $this->assertTrue($this->runProp($head)['can_approve']);
        $this->assertSame([false, false], [$this->runProp($teacher)['can_approve'], $this->runProp($teacher)['can_approve_section']]);
        $this->assertTrue($this->runProp($teacher)['can_generate'], 'a homeroom teacher still makes cards');
    }

    public function test_ui_the_approve_result_reaches_the_screen_as_counts_only(): void
    {
        $this->ready($this->pupil());

        $this->actingAs($this->admin)->followingRedirects()
            ->post(route('reports.cards.approve'), ['class_id' => $this->class->id, 'term_id' => $this->term->term_id])
            ->assertInertia(fn ($p) => $p->where('flash.approval.approved', 1)->where('flash.approval.remaining', 0)->has('flash.approval.skipped'));
    }

    public function test_ui_the_class_page_run_prop_is_deferred(): void
    {
        $page = $this->actingAs($this->admin)->get(route('reports.cards.index', ['class_id' => $this->class->id, 'term_id' => $this->term->term_id]))->assertOk()->viewData('page');

        $this->assertArrayNotHasKey('run', $page['props']);
        $this->assertSame(['run'], $page['deferredProps']['run']);
    }

    // ---- closing a term while cards are live -----------------------------------------------------------------------------------------------

    private function closeTerm(string $code = 'igcse'): void
    {
        app(SetReportCardTermAction::class)
            ->execute($this->admin, $this->term, Section::where('code', $code)->firstOrFail(), 'closed', 'The term is finished for cards.');
    }

    public function test_closing_a_card_term_is_refused_while_a_card_is_approved_or_published(): void
    {
        $s = $this->pupil();
        $this->ready($s);
        $this->approve();

        foreach (['approved', 'published'] as $state) {
            if ($state === 'published') {
                $this->publish();
            }
            try {
                $this->closeTerm();
                $this->fail("Closing must be refused while a card is {$state}.");
            } catch (InvalidArgumentException $e) {
                $this->assertStringContainsString('Unpublish and withdraw', $e->getMessage());
            }
            $this->assertTrue(ReportCardTerm::isOpen($this->term->id, Section::where('code', 'igcse')->value('id')));
        }
        $this->assertSame(0, AuditEvent::where('action', 'report_card.term_closed')->count());
    }

    public function test_closing_is_allowed_once_the_cards_are_unpublished_and_withdrawn_a_draft_never_blocks_it_and_other_sections_do_not(): void
    {
        $this->ready($this->pupil());
        $this->closeTerm('lower_secondary'); // an unrelated section, no cards: allowed
        $this->approve();
        $this->publish();
        app(ReverseReportCardsAction::class)->execute($this->admin, 'unpublish', $this->class, $this->term, 'Taking this down for a check.');
        app(ReverseReportCardsAction::class)->execute($this->admin, 'withdraw', $this->class, $this->term, 'Taking this down for a check.');

        $this->closeTerm();

        $this->assertFalse(ReportCardTerm::isOpen($this->term->id, Section::where('code', 'igcse')->value('id')));
        $this->assertSame(1, AuditEvent::where('action', 'report_card.term_closed')->where('after_json->section_id', Section::where('code', 'igcse')->value('id'))->count());
    }

    public function test_an_approved_card_of_another_section_does_not_block_closing_this_one(): void
    {
        $s = $this->pupil();
        $card = $this->ready($s);
        $this->approve();
        // The pupil belongs to igcse; closing a section with no pupils of its own is unaffected.
        $this->closeTerm('a_level');

        $this->assertSame('approved', $card->fresh()->status);
    }

    // ---- R6/R8: the way back ---------------------------------------------------------------------------------------------------------------

    public function test_r6_unpublish_needs_ten_characters_and_audits_the_length_only(): void
    {
        $s = $this->pupil();
        $card = $this->ready($s);
        $this->approve();
        $this->publish();
        $reason = 'Wrong report '.self::CANARY;

        try {
            app(ReverseReportCardsAction::class)->execute($this->admin, 'unpublish', $this->class, $this->term, 'too short');
            $this->fail('A short reason must be refused.');
        } catch (InvalidArgumentException) {
            $this->assertSame('published', $card->fresh()->status);
        }

        $result = app(ReverseReportCardsAction::class)->execute($this->admin, 'unpublish', $this->class, $this->term, $reason);
        $this->assertSame(['changed' => 1, 'skipped' => 0], $result);
        $this->assertSame('approved', $card->fresh()->status);
        $event = AuditEvent::where('action', 'report_card.unpublished')->firstOrFail();
        $this->assertSame(mb_strlen($reason), $event->after_json['reason_length']);
        $this->assertStringNotContainsString('Canary', json_encode([$event->before_json, $event->after_json]) ?: '');
        $this->assertArrayNotHasKey('last_reason', $card->fresh()->toArray());
    }

    public function test_r6_unpublish_reaches_a_published_version_even_when_a_newer_draft_exists(): void
    {
        $s = $this->pupil();
        $v1 = $this->ready($s);
        $this->approve();
        $this->publish();
        ReportComment::where('student_id', $s->id)->update(['class_teacher_notes' => 'A different comment for version two.']);
        $v2 = app(GenerateReportCardAction::class)->prepare($this->admin, $s, $this->term);
        $this->assertSame('draft', $v2->status);

        $result = app(ReverseReportCardsAction::class)->execute($this->admin, 'unpublish', $this->class, $this->term, 'Version one is wrong now.');

        $this->assertSame(['changed' => 1, 'skipped' => 0], $result);
        $this->assertSame('approved', $v1->fresh()->status);
    }

    public function test_r6_an_unpublished_stale_card_cannot_be_published_again_without_re_approval(): void
    {
        $s = $this->pupil();
        $card = $this->ready($s);
        $this->approve();
        $this->publish();
        ReportCard::flagStale($s->id, $this->term->id);
        app(ReverseReportCardsAction::class)->execute($this->admin, 'unpublish', $this->class, $this->term, 'Marks were corrected today.');

        $this->assertNotNull($card->fresh()->stale_at);
        $this->assertSame(['published' => 0, 'skipped' => ['stale' => 1]], $this->publish());
        $this->assertSame(1, $this->approve()['approved'], 'approving again rebuilds, compares and clears the flag');
        $this->assertSame(1, $this->publish()['published']);
    }

    public function test_r1_pupils_without_a_comment_do_not_use_the_budget_or_starve_the_rest(): void
    {
        foreach (range(1, 3) as $_) {
            $this->ready($this->pupil(comment: false));
        }
        $good = $this->ready($this->pupil());

        $result = $this->approve(budget: 0);

        $this->assertSame(1, $result['approved']);
        $this->assertSame(0, $result['remaining']);
        $this->assertSame(3, $result['skipped']['no_comment']);
        $this->assertSame('approved', $good->fresh()->status);
    }

    public function test_r8_withdraw_returns_an_approved_card_to_draft_with_a_reason(): void
    {
        $s = $this->pupil();
        $card = $this->ready($s);
        $this->approve();

        $this->assertSame(['changed' => 1, 'skipped' => 0], app(ReverseReportCardsAction::class)->execute($this->admin, 'withdraw', $this->class, $this->term, 'Teacher needs to fix a comment'));
        $this->assertSame('draft', $card->fresh()->status);
        $this->assertSame(1, AuditEvent::where('action', 'report_card.approval_withdrawn')->count());
        // A published card cannot be withdrawn directly: unpublish first.
        $this->approve();
        $this->publish();
        $this->assertSame(['changed' => 0, 'skipped' => 1], app(ReverseReportCardsAction::class)->execute($this->admin, 'withdraw', $this->class, $this->term, 'Teacher needs to fix a comment'));
    }
}
