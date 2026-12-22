<?php

namespace App\Modules\Attendance\Support;

use App\Modules\Assessment\Support\EntryKinds;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Term;

/** A closed or released term does not change silently: the register is read-only there unless an admin edit window is open. */
final class TermGate
{
    /** @param  SchoolClass  $class  with yearGroup.section loaded */
    public static function lockedMessage(Term $term, SchoolClass $class): ?string
    {
        $levelTerm = LevelTerm::where('term_id', $term->id)->where('level', EntryKinds::level($class->yearGroup->section->code))->first();
        if ($levelTerm === null || $levelTerm->isEditWindowOpen()) {
            return null;
        }

        return $levelTerm->isEditBlocked() || $levelTerm->results_released
            ? 'This term is closed for changes. Ask an administrator to open an edit window.'
            : null;
    }
}
