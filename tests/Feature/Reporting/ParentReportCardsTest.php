<?php

namespace Tests\Feature\Reporting;

use App\Models\User;
use App\Modules\Assessment\Support\ReleaseHold;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\Student;
use App\Modules\Identity\Models\Guardian;
use App\Modules\Reporting\Models\ReportCard;
use App\Modules\Reporting\Models\ReportTemplate;
use App\Modules\Reporting\Services\ParentReportCards;
use Database\Seeders\ReportingSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\MarksWorld;
use Tests\TestCase;

/** 4d-R10, R11 and R13 (parent side): a guardian reads and downloads ONLY published cards of own children, through one service, with no payload in any output. */
class ParentReportCardsTest extends TestCase
{
    use MarksWorld;
    use RefreshDatabase;

    private const CANARY = 'Canary Zuberi Mwangi';

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        Storage::fake('private');
        $this->seed(ReportingSeeder::class);
    }

    /** @param  list<Student>  $children */
    private function parentOf(array $children): User
    {
        $user = $this->makeUser('parent');
        $guardian = Guardian::factory()->create(['user_id' => $user->id]);
        foreach ($children as $child) {
            DB::table('guardian_student')->insert(['guardian_id' => $guardian->id, 'student_id' => $child->id]);
        }

        return $user;
    }

    private function child(string $year = 'Year 10'): Student
    {
        return $this->enrolStudent($this->classOf($year));
    }

    private function card(Student $s, string $state = 'published', int $version = 1): ReportCard
    {
        $card = ReportCard::factory()->{$state}()->create([
            'template_id' => ReportTemplate::where('key', 'secondary')->value('id'), 'student_id' => $s->id, 'level_term_id' => $this->term->id, 'version' => $version, 'payload' => ['comment' => ['text' => self::CANARY]],
        ]);
        $card->update(['pdf_path' => "report-cards/{$card->uuid}.pdf"]);
        Storage::disk('private')->put($card->pdf_path, '%PDF-1.4 fake');

        return $card->fresh();
    }

    /** @return list<string> */
    private function uuids(User $user): array
    {
        return array_column(app(ParentReportCards::class)->forGuardian($user), 'uuid');
    }

    private function download(User $user, string $uuid)
    {
        return $this->actingAs($user)->get(route('parent.report-cards.pdf', $uuid));
    }

    public function test_ui_the_parent_page_lists_own_published_cards_and_nothing_else(): void
    {
        $mine = $this->child();
        $other = $this->child();
        $draft = $this->child();
        $parent = $this->parentOf([$mine, $draft]);
        $this->parentOf([$other]); // another family with its own published card
        $published = $this->card($mine);
        $this->card($other);
        $this->card($draft, 'draft');

        $this->actingAs($parent)->get(route('parent.report-cards.index'))->assertOk()->assertInertia(fn ($p) => $p
            ->component('parent/report-cards')->has('children', 1)
            ->where('children.0.student_id', $mine->id)->where('children.0.cards.0.uuid', $published->uuid)->has('children.0.cards', 1));
    }

    public function test_ui_the_parent_page_carries_no_marks_comments_or_payload(): void
    {
        $mine = $this->child();
        $parent = $this->parentOf([$mine]);
        $this->card($mine);

        $json = json_encode($this->actingAs($parent)->get(route('parent.report-cards.index'))->assertOk()->viewData('page')['props']['children']);

        $this->assertStringNotContainsString('Canary', $json);
        $this->assertStringNotContainsString('payload', $json);
        $this->assertStringNotContainsString('pdf_path', $json);
    }

    public function test_ui_a_guardian_with_no_published_card_gets_an_empty_list_and_a_stranger_gets_the_same_never_another_familys_cards(): void
    {
        $theirs = $this->child();
        $this->card($theirs);
        $guardian = $this->parentOf([$this->child()]);
        $stranger = $this->makeUser('parent');

        $this->actingAs($guardian)->get(route('parent.report-cards.index'))->assertOk()->assertInertia(fn ($p) => $p->where('children', []));
        $this->actingAs($stranger)->get(route('parent.report-cards.index'))->assertOk()->assertInertia(fn ($p) => $p->where('children', []));
    }

    public function test_ui_only_a_guardian_account_gets_the_parent_menu_flag(): void
    {
        $guardian = $this->parentOf([$this->child()]);
        $staff = $this->makeUser('homeroom_teacher', 'igcse');

        $this->actingAs($guardian)->get(route('parent.report-cards.index'))->assertInertia(fn ($p) => $p->where('auth.is_guardian', true));
        $this->actingAs($staff)->get(route('parent.report-cards.index'))->assertInertia(fn ($p) => $p->where('auth.is_guardian', false));
    }

    public function test_r10_a_guardian_sees_published_cards_of_own_children_only(): void
    {
        $mine = $this->child();
        $theirs = $this->child();
        $parent = $this->parentOf([$mine]);
        $other = $this->parentOf([$theirs]);
        $own = $this->card($mine);
        $foreign = $this->card($theirs);

        $this->assertSame([$own->uuid], $this->uuids($parent));
        $this->assertSame([$foreign->uuid], $this->uuids($other));
        $this->download($parent, $foreign->uuid)->assertNotFound();
        $this->download($other, $own->uuid)->assertNotFound();
    }

    public function test_r10_a_card_that_is_not_published_is_never_returned(): void
    {
        $s = $this->child();
        $parent = $this->parentOf([$s]);
        foreach (['draft', 'approved', 'stale'] as $state) {
            $this->card($s, $state, version: 1 + ReportCard::where('student_id', $s->id)->count());
        }
        // Superseded (replaced by a newer version) is history, never shown.
        $this->card($s, 'published', 9)->update(['status' => 'superseded']);

        $this->assertSame([], $this->uuids($parent));
    }

    public function test_r10_a_stale_published_card_is_still_the_one_guardians_read(): void
    {
        $s = $this->child();
        $parent = $this->parentOf([$s]);
        $v1 = $this->card($s, 'published', 1);
        $v1->update(['stale_at' => now()]);
        $this->card($s, 'draft', 2);

        $this->assertSame([$v1->uuid], $this->uuids($parent));
    }

    public function test_r10_the_newest_published_version_wins(): void
    {
        $s = $this->child();
        $parent = $this->parentOf([$s]);
        $this->card($s, 'published', 1);
        $v2 = $this->card($s, 'published', 2);

        $this->assertSame([$v2->uuid], $this->uuids($parent));
    }

    public function test_r10_a_parent_with_children_in_two_sections_sees_each_childs_own_published_card(): void
    {
        $senior = $this->child('Year 10');
        $junior = $this->child('Year 7');
        $parent = $this->parentOf([$senior, $junior]);
        $seniorCard = $this->card($senior);
        $this->card($junior, 'approved');

        $this->assertSame([$seniorCard->uuid], $this->uuids($parent));
        $juniorCard = ReportCard::where('student_id', $junior->id)->firstOrFail();
        $juniorCard->update(['status' => 'published']);
        $this->assertEqualsCanonicalizing([$seniorCard->uuid, $juniorCard->uuid], $this->uuids($parent));
    }

    public function test_r10_a_pupil_who_left_and_a_held_pupil_are_not_returned(): void
    {
        $left = $this->child();
        $held = $this->child();
        $parent = $this->parentOf([$left, $held]);
        $this->card($left);
        $heldCard = $this->card($held);
        $left->update(['status' => 'left']);
        $this->assertEqualsCanonicalizing([$heldCard->uuid], $this->uuids($parent));

        $this->app->bind(ReleaseHold::class, fn () => new class extends ReleaseHold
        {
            public function heldStudentIds(int $levelTermId, array $studentIds): array
            {
                return $studentIds;
            }
        });
        $this->assertSame([], $this->uuids($parent));
    }

    public function test_r10_a_removed_guardian_link_reads_nothing(): void
    {
        $s = $this->child();
        $parent = $this->parentOf([$s]);
        $card = $this->card($s);
        DB::table('guardian_student')->where('student_id', $s->id)->delete();

        $this->assertSame([], $this->uuids($parent));
        $this->download($parent, $card->uuid)->assertNotFound();
    }

    public function test_r10_an_inactive_user_is_refused(): void
    {
        $s = $this->child();
        $parent = $this->parentOf([$s]);
        $parent->update(['is_active' => false]);

        $this->expectException(AuthorizationException::class);
        app(ParentReportCards::class)->forGuardian($parent);
    }

    public function test_r11_download_streams_the_private_pdf_with_no_store_and_audits_ids_only(): void
    {
        $s = $this->child();
        $parent = $this->parentOf([$s]);
        $card = $this->card($s);

        $response = $this->download($parent, $card->uuid)->assertOk();

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $event = AuditEvent::where('action', 'report_card.parent_downloaded')->firstOrFail();
        $this->assertSame(['student_id' => $s->id, 'level_term_id' => $this->term->id, 'version' => 1], $event->after_json);
        $this->assertStringNotContainsString('Canary', json_encode($event->toArray()) ?: '');
    }

    public function test_r11_a_missing_file_is_a_404_and_is_not_audited(): void
    {
        $s = $this->child();
        $parent = $this->parentOf([$s]);
        $card = $this->card($s);
        Storage::disk('private')->delete($card->pdf_path);

        $this->download($parent, $card->uuid)->assertNotFound();
        $this->assertSame(0, AuditEvent::where('action', 'report_card.parent_downloaded')->count());
    }

    public function test_r11_unpublish_then_download_is_a_404(): void
    {
        $s = $this->child();
        $parent = $this->parentOf([$s]);
        $card = $this->card($s);
        $this->download($parent, $card->uuid)->assertOk();

        $card->update(['status' => 'approved']);

        $this->download($parent, $card->uuid)->assertNotFound();
        $this->assertSame(1, AuditEvent::where('action', 'report_card.parent_downloaded')->count());
    }

    public function test_r11_a_guest_and_a_user_with_no_children_get_nothing(): void
    {
        $card = $this->card($this->child());

        $this->get(route('parent.report-cards.pdf', $card->uuid))->assertRedirect();
        $this->download($this->makeUser('admin'), $card->uuid)->assertForbidden();
        $this->download($this->makeUser('parent'), $card->uuid)->assertNotFound();
        $this->download($this->makeUser('parent'), 'not-a-uuid')->assertNotFound();
    }

    public function test_r11_downloads_are_throttled(): void
    {
        $s = $this->child();
        $parent = $this->parentOf([$s]);
        $card = $this->card($s);

        foreach (range(1, 20) as $_) {
            $this->download($parent, $card->uuid)->assertOk();
        }
        $this->download($parent, $card->uuid)->assertStatus(429);
    }

    public function test_r13_the_service_output_and_the_model_json_carry_no_payload_or_comment(): void
    {
        $s = $this->child();
        $parent = $this->parentOf([$s]);
        $card = $this->card($s);
        $card->update(['last_reason' => self::CANARY]);

        $this->assertStringNotContainsString('Canary', json_encode(app(ParentReportCards::class)->forGuardian($parent)) ?: '');
        $this->assertStringNotContainsString('Canary', $card->fresh()->toJson());
        $this->assertStringNotContainsString('Canary', json_encode(app(ParentReportCards::class)->find($parent, $card->uuid)) ?: '');
    }
}
