<?php

namespace App\Modules\Reporting\Actions;

use App\Models\User;
use App\Modules\Assessment\Models\ReportComment;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Services\AuditService;
use App\Modules\Reporting\Jobs\RenderReportCardJob;
use App\Modules\Reporting\Models\ReportCard;
use App\Modules\Reporting\Models\ReportCardTerm;
use App\Modules\Reporting\Support\CardException;
use Illuminate\Support\Facades\DB;

/**
 * Approves the cards of one class or section. A card is approved only when its term is open, the PDF is ready, it is not a DRAFT-watermarked
 * provisional card, the class comment is on it, and the data it was made from is still what the pupil's records say: the card is rebuilt and
 * compared by `data_hash` (a changed card becomes a NEW draft version and is not approved). Rebuilding costs queries, so one request works
 * for `$budget` seconds (at least one pupil, so a run always moves) and reports how many are left; the page asks again.
 * Outcomes: approved, remaining, and skipped by reason (no_card, not_ready, provisional, no_comment, changed, already_approved, or a CardException code).
 */
class ApproveReportCardsAction extends CardStateAction
{
    public const BUDGET_SECONDS = 20.0;

    public function __construct(private GenerateReportCardAction $generate) {}

    /**
     * @param  list<int>|null  $studentIds
     * @return array{approved: int, remaining: int, skipped: array<string, int>}
     *
     * @throws CardException
     */
    public function execute(User $actor, SchoolClass $class, LevelTerm $levelTerm, ?array $studentIds = null, float $budget = self::BUDGET_SECONDS): array
    {
        return $this->run($actor, $this->authorizeClass($actor, $class, $levelTerm), $levelTerm, $studentIds, $budget);
    }

    /** @return array{approved: int, remaining: int, skipped: array<string, int>} */
    public function executeSection(User $actor, Section $section, LevelTerm $levelTerm, float $budget = self::BUDGET_SECONDS): array
    {
        return $this->run($actor, $this->authorizeSection($actor, $section, $levelTerm), $levelTerm, null, $budget);
    }

    /**
     * @param  list<SchoolClass>  $classes
     * @param  list<int>|null  $only
     * @return array{approved: int, remaining: int, skipped: array<string, int>}
     */
    private function run(User $actor, array $classes, LevelTerm $levelTerm, ?array $only, float $budget): array
    {
        $deadline = microtime(true) + $budget;
        $out = ['approved' => 0, 'remaining' => 0, 'skipped' => []];
        $worked = 0;
        foreach ($classes as $class) {
            $class->loadMissing('yearGroup.section');
            if (! ReportCardTerm::isOpen($levelTerm->id, (int) $class->yearGroup->section_id)) {
                throw new CardException('term_not_open');
            }
            $ids = $this->pupils($class, $levelTerm, $only);
            $latest = $this->latest($levelTerm, $ids);
            // A pupil without a class comment is ruled out here for free: a rebuild that persists nothing must not eat the time budget and starve the rest.
            $commented = ReportComment::where('level_term_id', $levelTerm->id)->whereIn('student_id', $ids)->where('class_teacher_notes', '!=', '')->pluck('student_id')->flip();
            foreach ($ids as $id) {
                $card = $latest->get($id);
                $skip = $this->skipReason($card) ?? ($commented->has($id) ? null : 'no_comment');
                if ($skip !== null) {
                    $out['skipped'][$skip] = ($out['skipped'][$skip] ?? 0) + 1;

                    continue;
                }
                if ($worked > 0 && microtime(true) >= $deadline) {
                    $out['remaining']++;

                    continue;
                }
                $worked++;
                $result = $this->approveOne($actor, Student::findOrFail($id), $levelTerm);
                if ($result === 'approved') {
                    $out['approved']++;
                } else {
                    $out['skipped'][$result] = ($out['skipped'][$result] ?? 0) + 1;
                }
            }
        }

        return $out;
    }

    /** What the stored row alone already rules out (no rebuild needed). A published card that is flagged stale may be approved again. */
    private function skipReason(?ReportCard $card): ?string
    {
        return match (true) {
            $card === null => 'no_card',
            in_array($card->status, ReportCard::LOCKING, true) && $card->stale_at === null => 'already_approved',
            $card->render_state !== 'ready' => 'not_ready',
            $card->provisional => 'provisional',
            default => null,
        };
    }

    private function approveOne(User $actor, Student $student, LevelTerm $levelTerm): string
    {
        try {
            $fresh = $this->generate->prepare($actor, $student, $levelTerm);
        } catch (CardException $e) {
            return $e->failureCode;
        }

        return DB::transaction(function () use ($actor, $fresh): string {
            $row = ReportCard::whereKey($fresh->id)->lockForUpdate()->firstOrFail();
            // The rebuild wrote a newer version: that one is a draft to render and review, not this approval.
            $newer = ReportCard::where('student_id', $row->student_id)->where('level_term_id', $row->level_term_id)->where('version', '>', $row->version)->exists();
            if ($fresh->wasRecentlyCreated || $newer) {
                if ($fresh->wasRecentlyCreated) {
                    RenderReportCardJob::dispatch($fresh->id);
                }

                return 'changed';
            }
            if ($row->render_state !== 'ready') {
                return 'not_ready';
            }
            if ($row->provisional) {
                return 'provisional';
            }
            if (trim((string) ($row->payload['comment']['text'] ?? '')) === '') {
                return 'no_comment';
            }
            if (in_array($row->status, ReportCard::LOCKING, true) && $row->stale_at === null) {
                return 'already_approved';
            }
            $row->update(['status' => $row->status === 'draft' ? 'approved' : $row->status, 'approved_by' => $actor->id, 'approved_at' => now(), 'stale_at' => null]);
            AuditService::log($actor, 'report_card.approved', ReportCard::class, $row->id, null, [
                'student_id' => $row->student_id, 'level_term_id' => $row->level_term_id, 'version' => $row->version,
            ]);

            return 'approved';
        });
    }
}
