<?php

namespace App\Modules\Assessment\Support;

/** What each section enters. Both ratings kinds share a result type, so the section decides. */
class EntryKinds
{
    private const BY_SECTION = [
        'early_years' => ['skill'],
        'primary' => ['numeric', 'cpa'],
        'lower_secondary' => ['numeric'],
        'igcse' => ['numeric'],
        'a_level' => ['numeric'],
    ];

    /** @return list<string> A section added later enters marks, the one kind that is safe to assume. */
    public static function for(string $sectionCode): array
    {
        return self::BY_SECTION[$sectionCode] ?? ['numeric'];
    }

    /** The level_terms.level a section belongs to. */
    public static function level(string $sectionCode): string
    {
        return in_array($sectionCode, ['early_years', 'primary'], true) ? 'primary' : 'secondary';
    }
}
