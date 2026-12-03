<?php

namespace App\Modules\Core\Services;

use App\Models\User;
use App\Modules\Core\Models\AuditEvent;

class AuditService
{
    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public static function log(
        ?User $actor,
        string $action,
        string $entityType,
        int|string $entityId,
        ?array $before = null,
        ?array $after = null,
    ): void {
        AuditEvent::create([
            'actor_id' => $actor?->id,
            'actor_name' => $actor !== null ? $actor->name : 'system',
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => (string) $entityId,
            'before_json' => $before,
            'after_json' => $after,
            'created_at' => now(),
        ]);
    }
}
