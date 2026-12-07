<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Services\AuditService;
use Illuminate\Support\Facades\Gate;

class UpdateClassAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(SchoolClass $class, array $data, User $actor): SchoolClass
    {
        $class->loadMissing('yearGroup');

        Gate::forUser($actor)->authorize('update', $class);

        if (isset($data['year_group_id']) && (int) $data['year_group_id'] !== $class->year_group_id) {
            throw new \InvalidArgumentException("A class's year group cannot be changed after creation.");
        }

        $before = $class->toArray();

        $class->update([
            'stream' => array_key_exists('stream', $data) ? $data['stream'] : $class->stream,
            'is_active' => $data['is_active'] ?? $class->is_active,
        ]);

        AuditService::log($actor, 'update', 'class', $class->id, $before, $class->fresh()->toArray());

        return $class->fresh();
    }
}
