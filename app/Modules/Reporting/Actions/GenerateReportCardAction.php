<?php

namespace App\Modules\Reporting\Actions;

use App\Models\User;
use App\Modules\Assessment\Models\ResultRelease;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Services\AuditService;
use App\Modules\Reporting\Jobs\RenderReportCardJob;
use App\Modules\Reporting\Models\ReportCard;
use App\Modules\Reporting\Models\ReportCardTerm;
use App\Modules\Reporting\Support\CardDataBuilder;
use App\Modules\Reporting\Support\CardException;
use App\Modules\Reporting\Support\CardHash;
use App\Modules\Reporting\Support\ResolveReportTemplate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * Prepares a card version and queues its PDF. The data is read once and stored with the row. A new version exists only when the data hash changed;
 * asking again for the same data returns the same card (and retries a failed render). The audit row holds ids, the version and the template key.
 */
class GenerateReportCardAction
{
    public function __construct(private CardDataBuilder $builder) {}

    /** @throws CardException */
    public function execute(User $actor, Student $student, LevelTerm $levelTerm): ReportCard
    {
        $card = $this->prepare($actor, $student, $levelTerm);

        $stuck = $card->render_state === 'rendering' && $card->updated_at->lt(now()->subMinutes(10));
        if (in_array($card->render_state, ['queued', 'failed'], true) || $stuck) {
            $card->update(['render_state' => 'queued', 'failure_code' => null]);
            RenderReportCardJob::dispatch($card->id);
        }

        return $card;
    }

    /**
     * Reads and stores the card version without queueing a render: the class batch draws it in the same run. `wasRecentlyCreated` tells whether
     * a new version was written (false = the data hash was unchanged and the latest version came back).
     *
     * @throws CardException
     */
    public function prepare(User $actor, Student $student, LevelTerm $levelTerm): ReportCard
    {
        Gate::forUser($actor)->authorize('generate', [ReportCard::class, $student, $levelTerm]);

        $levelTerm->loadMissing('term');
        $enrollment = Enrollment::with('schoolClass.yearGroup.section')->where('student_id', $student->id)
            ->where('academic_year_id', $levelTerm->term->academic_year_id)->orderByDesc('id')->first();
        if ($enrollment === null) {
            throw new CardException('no_enrollment');
        }
        $yearGroup = $enrollment->schoolClass->yearGroup;
        // No card for a term the admin has not opened for this section (Term 1 stays closed).
        if (! ReportCardTerm::isOpen($levelTerm->id, (int) $yearGroup->section_id)) {
            throw new CardException('term_not_open');
        }
        $template = ResolveReportTemplate::for($yearGroup->section->code, $yearGroup->name);

        // Same rule as the Reports module: a section with a release row (freezing or released, even withdrawn) reads frozen results only.
        $release = ResultRelease::where('level_term_id', $levelTerm->id)->where('section_id', $yearGroup->section_id)->value('status');
        if ($release === 'freezing') {
            throw new CardException('release_in_progress');
        }
        $provisional = $release !== 'released';

        $payload = $this->builder->build($student, $levelTerm, $template, $provisional);
        $hash = CardHash::of($payload);

        $card = DB::transaction(function () use ($actor, $student, $levelTerm, $template, $payload, $hash, $provisional) {
            $latest = ReportCard::where('student_id', $student->id)->where('level_term_id', $levelTerm->id)->orderByDesc('version')->lockForUpdate()->first();
            if ($latest !== null && $latest->data_hash === $hash) {
                return $latest;
            }
            $card = ReportCard::create([
                'uuid' => (string) Str::uuid(), 'student_id' => $student->id, 'level_term_id' => $levelTerm->id, 'template_id' => $template->id,
                'template_version' => $template->version, 'version' => ($latest === null ? 0 : $latest->version) + 1, 'status' => 'draft', 'provisional' => $provisional,
                'render_state' => 'queued', 'payload' => $payload, 'data_hash' => $hash,
                'printed_on' => now('Africa/Dar_es_Salaam')->toDateString(), 'generated_by' => $actor->id,
            ]);
            // An older approved or published version no longer matches the records: it needs re-approval (parents keep reading it until then).
            ReportCard::flagStale($student->id, $levelTerm->id);
            AuditService::log($actor, 'report_card.generated', 'report_card', $card->id, null, [
                'student_id' => $student->id, 'level_term_id' => $levelTerm->id, 'version' => $card->version, 'template' => $template->key, 'provisional' => $provisional,
            ]);

            return $card;
        });

        return $card;
    }
}
