<?php

namespace App\Modules\Core\Actions;

use App\Modules\Core\Models\Section;

class StoreSectionAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data): Section
    {
        return Section::create([
            'code' => $data['code'],
            'name' => $data['name'],
            'sort_order' => $data['sort_order'] ?? 0,
            'is_active' => $data['is_active'] ?? true,
        ]);
    }
}
