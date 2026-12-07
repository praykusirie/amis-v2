<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Services\AuditService;

class StoreSectionAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, ?User $actor = null): Section
    {
        $section = Section::create([
            'code' => $data['code'],
            'name' => $data['name'],
            'sort_order' => $data['sort_order'] ?? 0,
            'is_active' => $data['is_active'] ?? true,
        ]);

        AuditService::log($actor, 'create', 'section', $section->id, null, $section->toArray());

        return $section;
    }
}
