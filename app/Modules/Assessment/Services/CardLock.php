<?php

namespace App\Modules\Assessment\Services;

use App\Modules\Reporting\Models\ReportCard;
use App\Modules\Reporting\Models\ReportCardTerm;
use Illuminate\Support\Facades\DB;

/**
 * The report-card lock on comments, CPA and skill ratings (4d). One rule:
 *  - where cards are OPEN for the (level term, section): a pupil's entries are refused while ANY card version of that pupil and term is
 *    approved, published or sent (an older published version still locks when a newer draft exists, so the lock cannot be lifted by regenerating).
 *    A head lifts it by unpublishing and withdrawing the approval. Pupils without an approved card stay editable, released or not;
 *  - where cards are NOT open (a closed term such as the frozen Term 1, or a section the admin has not opened): the older section-wide
 *    ReleaseGuard rule applies unchanged.
 * Marks never come here: they keep going through ReleaseGuard::assertMarksOpen and the 3.8 corrections. Call it inside the transaction that writes.
 */
class CardLock
{
    /**
     * @param  list<int>  $studentIds  the pupils this save or screen touches; [] = a screen with no pupil in particular
     *
     * @throws EntryLockedException
     */
    public function assertWritable(int $levelTermId, int $sectionId, array $studentIds): void
    {
        if (! ReportCardTerm::isOpen($levelTermId, $sectionId)) {
            app(ReleaseGuard::class)->assertNotReleased($levelTermId, $sectionId);

            return;
        }
        if ($this->lockedStudentIds($levelTermId, $studentIds) !== []) {
            throw new EntryLockedException('A report card for a pupil in this save is approved, so comments and ratings cannot be changed. Ask a head to withdraw the approval first. Nothing was saved.');
        }
    }

    /**
     * The pupils a grid shows as locked: only where cards are open (elsewhere the section-wide rule already makes the whole grid read only).
     *
     * @param  list<int>  $studentIds
     * @return array<int, true>
     */
    public function lockedForGrid(int $levelTermId, int $sectionId, array $studentIds): array
    {
        return ReportCardTerm::isOpen($levelTermId, $sectionId) ? array_fill_keys($this->lockedStudentIds($levelTermId, $studentIds), true) : [];
    }

    /**
     * @param  list<int>  $studentIds
     * @return list<int>
     */
    public function lockedStudentIds(int $levelTermId, array $studentIds): array
    {
        if ($studentIds === []) {
            return [];
        }

        return DB::table('report_cards as c')->where('c.level_term_id', $levelTermId)->whereIn('c.student_id', array_map('intval', $studentIds))
            ->whereIn('c.status', ReportCard::LOCKING)
            ->distinct()->pluck('c.student_id')->map(fn ($id) => (int) $id)->all();
    }
}
