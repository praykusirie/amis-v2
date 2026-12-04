<?php

namespace App\Modules\Core\Factories;

use App\Modules\Core\Models\AuditEvent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AuditEvent>
 */
class AuditEventFactory extends Factory
{
    protected $model = AuditEvent::class;

    public function definition(): array
    {
        return [
            'actor_id' => null,
            'actor_name' => fake()->name(),
            'action' => fake()->randomElement(['role.assigned', 'permission.granted', 'permission.revoked']),
            'entity_type' => 'App\\Models\\User',
            'entity_id' => (string) fake()->numberBetween(1, 1000),
            'before_json' => null,
            'after_json' => null,
            'created_at' => now(),
        ];
    }
}
