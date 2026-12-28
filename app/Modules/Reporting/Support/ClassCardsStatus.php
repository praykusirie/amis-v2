<?php

namespace App\Modules\Reporting\Support;

use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use App\Modules\Reporting\Models\ReportCard;
use App\Modules\Reporting\Models\ReportCardBatch;
use App\Modules\Reporting\Models\ReportCardBatchItem;

/**
 * What the class page shows: one row per enrolled pupil (none, generating, ready, draft, failed) and the latest run. Counts are counted from the
 * rows, never invented. A failure reads as a plain sentence from its code; no mark or comment leaves this class.
 */
class ClassCardsStatus
{
    public const BATCH_MESSAGES = ['job_failed' => 'The run stopped unexpectedly. Try again.'];

    /**
     * @param  list<int>  $studentIds
     * @return array{pupils: list<array<string, mixed>>, counts: array<string, int>, batch: array<string, mixed>|null}
     */
    public function for(SchoolClass $class, LevelTerm $levelTerm, array $studentIds): array
    {
        $batch = ReportCardBatch::where('class_id', $class->id)->where('level_term_id', $levelTerm->id)->orderByDesc('id')->first();
        $items = $batch === null ? collect() : $batch->items()->get()->keyBy('student_id');
        // Only the columns the page needs: the payload holds names, marks and comments and is read on no poll.
        $all = ReportCard::select(['id', 'student_id', 'version', 'status', 'stale_at', 'render_state', 'provisional', 'failure_code', 'updated_at'])
            ->where('level_term_id', $levelTerm->id)->whereIn('student_id', $studentIds)->orderByDesc('version')->get();
        $cards = $all->unique('student_id')->keyBy('student_id');
        // A pupil whose newest version is not yet approved but an older one is approved or published: "needs re-approval".
        $hadLive = $all->filter(fn (ReportCard $c) => in_array($c->status, ReportCard::LOCKING, true) || $c->status === 'superseded')->groupBy('student_id');

        $pupils = [];
        foreach (Student::whereIn('id', $studentIds)->orderBy('last_name')->orderBy('first_name')->get() as $student) {
            [$state, $problem] = $this->state($cards->get($student->id), $items->get($student->id), $batch, $hadLive->has($student->id));
            $pupils[] = [
                'id' => $student->id, 'name' => trim($student->last_name.', '.$student->first_name), 'admission' => $student->admission_number,
                'state' => $state, 'problem' => $problem,
            ];
        }
        // `counts` keeps its 4c shape (an approved, published or re-approval pupil still has a ready card); `approval` splits those out.
        $counts = array_fill_keys(['none', 'generating', 'ready', 'draft', 'failed'], 0);
        $approval = array_fill_keys(['approved', 'published', 'reapproval'], 0);
        foreach ($pupils as $p) {
            if (isset($approval[$p['state']])) {
                $approval[$p['state']]++;
            }
            $counts[isset($approval[$p['state']]) ? 'ready' : $p['state']]++;
        }

        return ['pupils' => $pupils, 'counts' => $counts + ['total' => count($pupils)], 'approval' => $approval, 'batch' => $batch === null ? null : $this->batch($batch)];
    }

    /** @return array{0: string, 1: string|null} */
    private function state(?ReportCard $card, ?ReportCardBatchItem $item, ?ReportCardBatch $batch, bool $hadLive = false): array
    {
        // A failure of the run is old news once a newer card of that pupil is ready (made on the single-card page, say).
        $mended = $item !== null && $card !== null && $card->render_state === 'ready' && $card->updated_at->gt($item->updated_at);
        if ($item !== null && $item->state === 'failed' && ! $mended) {
            return ['failed', $this->message($item->failure_code)];
        }
        if ($item !== null && $item->state === 'pending' && $batch !== null && $batch->isActive()) {
            return ['generating', null];
        }
        if ($card === null) {
            return ['none', null];
        }

        return match ($card->render_state) {
            'ready' => [$this->readyState($card, $hadLive), null],
            'failed' => ['failed', $this->message($card->failure_code)],
            default => ['generating', null],
        };
    }

    private function readyState(ReportCard $card, bool $hadLive): string
    {
        return match (true) {
            $card->provisional => 'draft',
            $card->status === 'draft' => $hadLive ? 'reapproval' : 'ready',
            in_array($card->status, ReportCard::LOCKING, true) && $card->stale_at !== null => 'reapproval',
            $card->status === 'approved' => 'approved',
            default => 'published', // published or sent
        };
    }

    private function message(?string $code): string
    {
        return ($code === null ? null : (CardException::MESSAGES[$code] ?? self::BATCH_MESSAGES[$code] ?? null)) ?? 'The card could not be made.';
    }

    /** @return array<string, mixed> */
    private function batch(ReportCardBatch $batch): array
    {
        return [
            'uuid' => $batch->uuid, 'status' => $batch->status, 'active' => $batch->isActive(), 'stale' => $batch->isStale(), 'total' => $batch->total,
            'done' => $batch->done, 'failed' => $batch->failed, 'pending' => max(0, $batch->total - $batch->done - $batch->failed),
            'problem' => $batch->failure_code === null ? null : $this->message($batch->failure_code),
            'zip_ready' => $batch->zipAvailable(), 'zip_files' => $batch->zip_files, 'zip_drafts' => $batch->zip_drafts,
            'zip_expires' => $batch->zip_expires_at?->timezone('Africa/Dar_es_Salaam')->format('j M Y'),
            'updated' => $batch->updated_at->timezone('Africa/Dar_es_Salaam')->format('H:i:s'),
        ];
    }
}
