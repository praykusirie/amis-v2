<?php

namespace App\Modules\Reporting\Actions;

use App\Models\User;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Services\AuditService;
use App\Modules\Reporting\Models\ReportCard;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The two ways back, both with a reason of 10+ characters (kept on the row, hidden; the audit row holds its LENGTH only):
 *  - unpublish: the latest published version goes back to approved, and guardians stop reading it at once;
 *  - withdraw: the latest approved version goes back to draft, which lifts the card lock so comments and ratings can change (a head's unlock).
 * A card that was sent (4e) cannot be unpublished here. Works even when the term has been closed again.
 */
class ReverseReportCardsAction extends CardStateAction
{
    public const MODES = ['unpublish' => ['published', 'approved', 'report_card.unpublished'], 'withdraw' => ['approved', 'draft', 'report_card.approval_withdrawn']];

    /**
     * @param  list<int>|null  $studentIds
     * @return array{changed: int, skipped: int}
     */
    public function execute(User $actor, string $mode, SchoolClass $class, LevelTerm $levelTerm, string $reason, ?array $studentIds = null): array
    {
        $classes = $this->authorizeClass($actor, $class, $levelTerm);
        $this->check($mode, $reason);

        return $this->run($actor, $mode, $classes, $levelTerm, $reason, $studentIds);
    }

    /** @return array{changed: int, skipped: int} */
    public function executeSection(User $actor, string $mode, Section $section, LevelTerm $levelTerm, string $reason): array
    {
        $classes = $this->authorizeSection($actor, $section, $levelTerm);
        $this->check($mode, $reason);

        return $this->run($actor, $mode, $classes, $levelTerm, $reason, null);
    }

    private function check(string $mode, string $reason): void
    {
        if (! isset(self::MODES[$mode]) || mb_strlen(trim($reason)) < 10) {
            throw new InvalidArgumentException('A reason of at least 10 characters is needed.');
        }
    }

    /**
     * @param  list<SchoolClass>  $classes
     * @param  list<int>|null  $only
     * @return array{changed: int, skipped: int}
     */
    private function run(User $actor, string $mode, array $classes, LevelTerm $levelTerm, string $reason, ?array $only): array
    {
        [$from, $to, $action] = self::MODES[$mode];
        $out = ['changed' => 0, 'skipped' => 0];
        foreach ($classes as $class) {
            foreach ($this->pupils($class, $levelTerm, $only) as $studentId) {
                $done = DB::transaction(function () use ($actor, $mode, $studentId, $levelTerm, $reason, $from, $to, $action): bool {
                    $row = ReportCard::select(['id', 'student_id', 'level_term_id', 'version', 'status'])
                        ->where('student_id', $studentId)->where('level_term_id', $levelTerm->id)->where('status', $from)->orderByDesc('version')->lockForUpdate()->first();
                    // The newest row IN the "from" state: a published version stays reachable even when a newer draft exists (guardians still read it).
                    if ($row === null) {
                        return false;
                    }
                    // Unpublishing keeps a stale flag: the card must be approved again (rebuilt and compared) before it can be published.
                    $row->update(['status' => $to, 'reversed_by' => $actor->id, 'reversed_at' => now(), 'last_reason' => trim($reason)] + ($mode === 'withdraw' ? ['stale_at' => null] : []));
                    AuditService::log($actor, $action, ReportCard::class, $row->id, ['status' => $from], [
                        'student_id' => $studentId, 'level_term_id' => $levelTerm->id, 'version' => $row->version, 'status' => $to, 'reason_length' => mb_strlen(trim($reason)),
                    ]);

                    return true;
                });
                $out[$done ? 'changed' : 'skipped']++;
            }
        }

        return $out;
    }
}
