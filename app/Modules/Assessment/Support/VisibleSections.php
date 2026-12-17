<?php

namespace App\Modules\Assessment\Support;

use App\Models\User;
use App\Modules\Core\Models\Section;
use Illuminate\Support\Collection;

class VisibleSections
{
    /** @return Collection<int, Section> */
    public static function for(User $user): Collection
    {
        $query = $user->hasRole(['super_admin', 'admin']) ? Section::query() : $user->scopedSections();

        return $query->orderBy('sections.sort_order')->get(['sections.id', 'sections.name', 'sections.code']);
    }
}
