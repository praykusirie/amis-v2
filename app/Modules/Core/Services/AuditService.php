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
        // Jobs and console commands have no matched route, so no client to record.
        $request = request()->route() ? request() : null;

        // An import command binds a label so its rows read "legacy import", not the admin's name.
        $label = app()->bound('audit.actor_label') ? (string) app('audit.actor_label') : null;

        AuditEvent::create([
            'actor_id' => $actor?->id,
            'actor_name' => $label ?? ($actor !== null ? $actor->name : 'system'),
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => (string) $entityId,
            'before_json' => $before,
            'after_json' => $after,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
            'created_at' => now(),
        ]);
    }
}
