<?php

namespace App\Modules\Assessment\Services;

use App\Models\User;

/**
 * Whether a comment may be written now. A comment follows the marks window: a closed term needs an open edit window.
 * Releasing results does not lock comments; they reach parents on the report card, so only a generated report card does.
 * Call it inside the transaction that writes the comment. Task 3.8 (corrections) and Phase 4 change only this class.
 */
class CommentFreeze
{
    public function __construct(private EntryWindow $window) {}

    /**
     * @param  list<int>  $studentIds
     *
     * @throws EntryLockedException
     */
    public function assertWritable(int $levelTermId, User $actor, array $studentIds): void
    {
        $this->window->assertOpen($levelTermId, $actor);

        foreach ($studentIds as $studentId) {
            if ($this->lockedByReportCard($studentId, $levelTermId)) {
                throw new EntryLockedException('The report card for this term has been generated, so the comment can no longer be changed.');
            }
        }
    }

    /**
     * The Phase 4 hook: true once a report card is generated for this student and term (v1 locked the
     * whole-report comment at that point). There are no report cards yet, so nothing is locked.
     */
    protected function lockedByReportCard(int $studentId, int $levelTermId): bool
    {
        return false;
    }
}
