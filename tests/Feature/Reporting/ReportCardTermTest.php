<?php

namespace Tests\Feature\Reporting;

use App\Models\User;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\Section;
use App\Modules\Reporting\Actions\GenerateReportCardAction;
use App\Modules\Reporting\Actions\StartClassBatchAction;
use App\Modules\Reporting\Models\ReportCard;
use App\Modules\Reporting\Models\ReportCardBatch;
use App\Modules\Reporting\Models\ReportCardTerm;
use App\Modules\Reporting\Support\CardException;
use Database\Seeders\ReportingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ReportsWorld;
use Tests\TestCase;

/** 4c-R20: no batch or card for a term the admin has not opened for the section. Term 1 is never opened by the code. */
class ReportCardTermTest extends TestCase
{
    use RefreshDatabase;
    use ReportsWorld;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        $this->seed(ReportingSeeder::class);
        $this->admin = $this->makeUser('admin');
    }

    private function secondaryPupil(): array
    {
        $class = $this->classOf('Year 10');

        return [$this->enrolStudent($class), $class];
    }

    private function igcse(): Section
    {
        return Section::where('code', 'igcse')->firstOrFail();
    }

    public function test_4c_r20_nothing_opens_a_term_by_itself(): void
    {
        $this->assertSame(0, ReportCardTerm::count());
    }

    public function test_4c_r20_a_card_is_refused_for_a_term_with_no_open_row_and_for_a_closed_one(): void
    {
        [$student, $class] = $this->secondaryPupil();

        foreach ([null, 'closed'] as $mode) {
            if ($mode !== null) {
                ReportCardTerm::create(['level_term_id' => $this->term->id, 'section_id' => $this->igcse()->id, 'mode' => $mode]);
            }
            try {
                app(GenerateReportCardAction::class)->execute($this->admin, $student, $this->term);
                $this->fail('A card was made for a term that is not open.');
            } catch (CardException $e) {
                $this->assertSame('term_not_open', $e->failureCode);
            }
            try {
                app(StartClassBatchAction::class)->execute($this->admin, $class, $this->term);
                $this->fail('A batch was made for a term that is not open.');
            } catch (CardException $e) {
                $this->assertSame('term_not_open', $e->failureCode);
            }
        }
        $this->assertSame(0, ReportCard::count() + ReportCardBatch::count());
    }

    public function test_4c_r20_the_open_row_is_per_section(): void
    {
        [$student] = $this->secondaryPupil();
        ReportCardTerm::create(['level_term_id' => $this->term->id, 'section_id' => Section::where('code', 'primary')->value('id'), 'mode' => 'open']);

        $this->expectException(CardException::class);
        app(GenerateReportCardAction::class)->execute($this->admin, $student, $this->term);
    }

    public function test_an_admin_opens_and_closes_a_term_and_the_audit_keeps_the_reason_length_only(): void
    {
        $reason = 'Results checked with Zuberi Mwangi';
        $this->actingAs($this->admin)->put('/reports/cards/terms', ['term_id' => $this->term->term_id, 'section_id' => $this->igcse()->id, 'mode' => 'open', 'reason' => $reason])
            ->assertRedirect()->assertSessionHasNoErrors();

        $row = ReportCardTerm::firstOrFail();
        $this->assertSame(['open', $this->admin->id, $reason], [$row->mode, $row->opened_by, $row->reason]);
        $this->assertArrayNotHasKey('reason', $row->toArray());
        $audit = AuditEvent::where('action', 'report_card.term_opened')->firstOrFail();
        $this->assertSame(mb_strlen($reason), $audit->after_json['reason_length']);
        $this->assertStringNotContainsString('Zuberi', json_encode(AuditEvent::all()->toArray()));

        $this->actingAs($this->admin)->put('/reports/cards/terms', ['term_id' => $this->term->term_id, 'section_id' => $this->igcse()->id, 'mode' => 'closed', 'reason' => 'Marks are being corrected'])->assertRedirect();
        $this->assertSame('closed', $row->fresh()->mode);
        $this->assertSame(1, ReportCardTerm::count());
        $this->assertSame(1, AuditEvent::where('action', 'report_card.term_closed')->count());
        $this->assertSame(['mode' => 'open'], AuditEvent::where('action', 'report_card.term_closed')->firstOrFail()->before_json);
    }

    public function test_a_reason_under_ten_characters_is_refused_next_to_the_field(): void
    {
        $this->actingAs($this->admin)->put('/reports/cards/terms', ['term_id' => $this->term->term_id, 'section_id' => $this->igcse()->id, 'mode' => 'open', 'reason' => 'too short'])
            ->assertSessionHasErrors('reason');
        $this->assertSame(0, ReportCardTerm::count());
    }

    public function test_only_admin_and_super_admin_open_a_term(): void
    {
        $body = ['term_id' => $this->term->term_id, 'section_id' => $this->igcse()->id, 'mode' => 'open', 'reason' => 'Results are ready to print'];
        foreach ([['head_of_secondary', 'igcse'], ['homeroom_teacher', 'igcse'], ['subject_teacher', 'igcse'], ['deputy_upper_secondary', 'igcse']] as [$role, $section]) {
            $this->actingAs($this->makeUser($role, $section))->put('/reports/cards/terms', $body)->assertForbidden();
        }
        $this->assertSame(0, ReportCardTerm::count());

        $this->actingAs($this->makeUser('super_admin'))->put('/reports/cards/terms', $body)->assertRedirect();
        $this->assertSame(1, ReportCardTerm::count());
    }

    public function test_the_term_route_is_throttled(): void
    {
        $body = ['term_id' => $this->term->term_id, 'section_id' => $this->igcse()->id, 'mode' => 'open', 'reason' => 'Results are ready to print'];
        for ($i = 0; $i < 10; $i++) {
            $this->actingAs($this->admin)->put('/reports/cards/terms', $body)->assertRedirect();
        }
        $this->actingAs($this->admin)->put('/reports/cards/terms', $body)->assertStatus(429);
    }
}
