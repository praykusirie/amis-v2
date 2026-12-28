<?php

namespace App\Modules\Reporting\Actions;

use App\Models\User;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Services\AuditService;
use App\Modules\Reporting\Models\ReportCard;
use App\Modules\Reporting\Models\ReportCardTerm;
use App\Modules\Reporting\Support\CardException;
use Illuminate\Support\Facades\DB;

/**
 * Makes the approved cards of a class or section visible to guardians. Only the LATEST version of a pupil, approved and not stale, is published;
 * the older approved or published versions of that pupil and term become `superseded` in the same transaction, so a guardian only ever reads the
 * newest published version. Nothing is sent: sending is 4e. Outcomes: published, skipped by reason (no_card, not_approved, stale, already_published).
 */
class PublishReportCardsAction extends CardStateAction
{
    /**
     * @param  list<int>|null  $studentIds
     * @return array{published: int, skipped: array<string, int>}
     *
     * @throws CardException
     */
    public function execute(User $actor, SchoolClass $class, LevelTerm $levelTerm, ?array $studentIds = null): array
    {
        return $this->run($actor, $this->authorizeClass($actor, $class, $levelTerm), $levelTerm, $studentIds);
    }

    /** @return array{published: int, skipped: array<string, int>} */
    public function executeSection(User $actor, Section $section, LevelTerm $levelTerm): array
    {
        return $this->run($actor, $this->authorizeSection($actor, $section, $levelTerm), $levelTerm, null);
    }

    /**
     * @param  list<SchoolClass>  $classes
     * @param  list<int>|null  $only
     * @return array{published: int, skipped: array<string, int>}
     */
    private function run(User $actor, array $classes, LevelTerm $levelTerm, ?array $only): array
    {
        $out = ['published' => 0, 'skipped' => []];
        foreach ($classes as $class) {
            $class->loadMissing('yearGroup.section');
            if (! ReportCardTerm::isOpen($levelTerm->id, (int) $class->yearGroup->section_id)) {
                throw new CardException('term_not_open');
            }
            foreach ($this->pupils($class, $levelTerm, $only) as $studentId) {
                $result = $this->publishOne($actor, $studentId, $levelTerm);
                if ($result === 'published') {
                    $out['published']++;
                } else {
                    $out['skipped'][$result] = ($out['skipped'][$result] ?? 0) + 1;
                }
            }
        }

        return $out;
    }

    private function publishOne(User $actor, int $studentId, LevelTerm $levelTerm): string
    {
        return DB::transaction(function () use ($actor, $studentId, $levelTerm): string {
            $row = ReportCard::select(['id', 'student_id', 'level_term_id', 'version', 'status', 'render_state', 'provisional', 'stale_at', 'pdf_path'])
                ->where('student_id', $studentId)->where('level_term_id', $levelTerm->id)->orderByDesc('version')->lockForUpdate()->first();
            if ($row === null) {
                return 'no_card';
            }
            if (in_array($row->status, ReportCard::LIVE, true)) {
                return 'already_published';
            }
            if ($row->status !== 'approved') {
                return 'not_approved';
            }
            if ($row->stale_at !== null) {
                return 'stale';
            }
            if ($row->render_state !== 'ready' || $row->provisional || $row->pdf_path === null) {
                return 'not_approved';
            }
            $row->update(['status' => 'published', 'published_by' => $actor->id, 'published_at' => now()]);
            ReportCard::where('student_id', $studentId)->where('level_term_id', $levelTerm->id)->where('version', '<', $row->version)
                ->whereIn('status', ['approved', 'published'])->update(['status' => 'superseded']);
            AuditService::log($actor, 'report_card.published', ReportCard::class, $row->id, null, [
                'student_id' => $studentId, 'level_term_id' => $levelTerm->id, 'version' => $row->version,
            ]);

            return 'published';
        });
    }
}
