<?php

namespace App\Modules\Homework\Support;

use App\Modules\Assessment\Support\EntryKinds;
use App\Modules\Core\Models\CurrentLevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Term;
use App\Modules\Homework\Exceptions\HomeworkException;

/** The term of a post is never typed: it is the current term of the class's level (primary or secondary). */
final class HomeworkTerm
{
    /** @param  SchoolClass  $class  with yearGroup.section loaded */
    public static function for(SchoolClass $class): Term
    {
        $level = EntryKinds::level($class->yearGroup->section->code);
        $termId = CurrentLevelTerm::find($level)?->levelTerm?->term_id;

        return ($termId ? Term::find($termId) : null) ?? throw new HomeworkException("No term is open for {$level} classes yet. Ask an administrator to set the current term.");
    }
}
