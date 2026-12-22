<?php

namespace App\Modules\Assessment\Support;

/**
 * The finance hook (Phase 10): children whose results a guardian may not see yet, for example while fees are unpaid.
 * It hides results from parents only, never from staff, and never touches a snapshot. Nothing holds a child today.
 */
class ReleaseHold
{
    /**
     * @param  list<int>  $studentIds
     * @return list<int> the ids held back
     */
    public function heldStudentIds(int $levelTermId, array $studentIds): array
    {
        return [];
    }
}
