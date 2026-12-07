<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
use App\Modules\Core\Models\YearGroup;
use App\Modules\Core\Services\AuditService;
use Illuminate\Support\Facades\Gate;

class StoreYearGroupAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, User $actor): YearGroup
    {
        Gate::forUser($actor)->authorize('createInSection', [YearGroup::class, (int) $data['section_id']]);

        $yearGroup = YearGroup::create([
            'section_id' => $data['section_id'],
            'name' => $data['name'],
            'separate_stream' => $data['separate_stream'] ?? false,
            'sort_order' => $data['sort_order'] ?? 0,
            'is_active' => $data['is_active'] ?? true,
        ]);

        AuditService::log($actor, 'create', 'year_group', $yearGroup->id, null, $yearGroup->toArray());

        return $yearGroup;
    }
}
