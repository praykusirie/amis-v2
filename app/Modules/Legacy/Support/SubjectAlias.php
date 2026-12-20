<?php

namespace App\Modules\Legacy\Support;

use App\Modules\Legacy\Services\TeachingSetup;
use Illuminate\Support\Facades\DB;

/** [13c follow-up] In IGCSE the v1 subject "ICT" is the optional subject "Computer Science" (owner decision). Only the id map is touched, never a subject row. */
final class SubjectAlias
{
    public const SECTION = 'igcse';

    public const KEY = 'subjalias-ict-computer-science';

    /** @return list<int> v1 subject ids named ICT */
    public static function ictIds(LegacyReader $reader): array
    {
        $ids = [];
        foreach ($reader->all('subjects', ['id', 'subject_name']) as $s) {
            if (TeachingSetup::key((string) $s->subject_name) === 'ict') {
                $ids[] = (int) $s->id;
            }
        }

        return $ids;
    }

    /** The existing v2 Computer Science subject of the IGCSE section; null when there is none (nothing is ever created). */
    public static function targetId(): ?int
    {
        $section = DB::table('sections')->where('code', self::SECTION)->value('id');
        if ($section === null) {
            return null;
        }
        foreach (DB::table('subjects')->where('section_id', $section)->get(['id', 'name']) as $s) {
            if (TeachingSetup::key((string) $s->name) === 'computer science') {
                return (int) $s->id;
            }
        }

        return null;
    }

    public static function legacyKey(int $v1Subject): string
    {
        return "s{$v1Subject}-".self::SECTION;
    }
}
