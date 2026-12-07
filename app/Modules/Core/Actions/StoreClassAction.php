<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\YearGroup;
use App\Modules\Core\Services\AuditService;
use Illuminate\Support\Facades\Gate;

class StoreClassAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, User $actor): SchoolClass
    {
        $yearGroup = YearGroup::findOrFail((int) $data['year_group_id']);

        Gate::forUser($actor)->authorize('createInYearGroup', [SchoolClass::class, $yearGroup->section_id]);

        $class = SchoolClass::create([
            'year_group_id' => $data['year_group_id'],
            'stream' => $data['stream'] ?? null,
            'is_active' => $data['is_active'] ?? true,
        ]);

        AuditService::log($actor, 'create', 'class', $class->id, null, $class->toArray());

        return $class;
    }
}
