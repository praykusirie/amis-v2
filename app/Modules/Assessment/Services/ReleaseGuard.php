<?php

namespace App\Modules\Assessment\Services;

use App\Modules\Assessment\Models\ResultRelease;

/**
 * Ratings and comments are not snapshotted in 3.8 (Phase 4 freezes them with the report card), so once a section's results are
 * released their entry is refused, even inside an edit window. A withdrawn release lifts the refusal. Call it inside the transaction that writes.
 */
class ReleaseGuard
{
    /**
     * Marks of a released section change only through a correction (a new snapshot version), so the grid is refused even inside an edit
     * window and even after a withdrawal: the snapshots stay the truth, and a live score must not drift from them.
     *
     * @throws EntryLockedException
     */
    public function assertMarksOpen(int $levelTermId, int $sectionId): void
    {
        if (ResultRelease::where(['level_term_id' => $levelTermId, 'section_id' => $sectionId])->whereIn('status', ['freezing', 'released'])->exists()) {
            throw new EntryLockedException('Results are released. Use a correction.');
        }
    }

    /** @throws EntryLockedException */
    public function assertNotReleased(int $levelTermId, int $sectionId): void
    {
        $out = ResultRelease::where(['level_term_id' => $levelTermId, 'section_id' => $sectionId])
            ->whereIn('status', ['freezing', 'released'])->whereNull('withdrawn_at')->exists();

        if ($out) {
            throw new EntryLockedException('The results for this section are released, so ratings and comments cannot be changed. Ask an administrator to withdraw the release first.');
        }
    }
}
