<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
use App\Modules\Core\Models\YearGroup;
use App\Modules\Core\Services\AuditService;
use Illuminate\Support\Facades\Gate;

class UpdateYearGroupAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(YearGroup $yearGroup, array $data, User $actor): YearGroup
    {
        Gate::forUser($actor)->authorize('update', $yearGroup);

        if (isset($data['section_id']) && (int) $data['section_id'] !== $yearGroup->section_id) {
            throw new \InvalidArgumentException('A year group\'s section cannot be changed after creation.');
        }

        $before = $yearGroup->toArray();

        $yearGroup->update([
            'name' => $data['name'] ?? $yearGroup->name,
            'separate_stream' => $data['separate_stream'] ?? $yearGroup->separate_stream,
            'sort_order' => $data['sort_order'] ?? $yearGroup->sort_order,
            'is_active' => $data['is_active'] ?? $yearGroup->is_active,
        ]);

        AuditService::log($actor, 'update', 'year_group', $yearGroup->id, $before, $yearGroup->fresh()->toArray());

        return $yearGroup->fresh();
    }
}
