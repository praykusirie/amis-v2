<?php

namespace App\Modules\Core\Actions;

use App\Modules\Core\Models\CurrentLevelTerm;

/** The current term of each level as plain text for the top bar, e.g. "Term 1, 2026-2027". */
class ListCurrentTermLabelsAction
{
    /**
     * @return list<array{level: string, label: string}>
     */
    public function execute(): array
    {
        return CurrentLevelTerm::query()
            ->with('levelTerm.term.academicYear')
            ->orderBy('level')
            ->get()
            ->filter(fn (CurrentLevelTerm $pointer) => $pointer->levelTerm?->term?->academicYear !== null)
            ->map(fn (CurrentLevelTerm $pointer) => [
                'level' => $pointer->level,
                'label' => $pointer->levelTerm->term->name.', '.$pointer->levelTerm->term->academicYear->year_label,
            ])
            ->values()
            ->all();
    }
}
