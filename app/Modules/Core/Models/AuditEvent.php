<?php

namespace App\Modules\Core\Models;

use App\Models\User;
use App\Modules\Core\Factories\AuditEventFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property array<string, mixed>|null $before_json
 * @property array<string, mixed>|null $after_json
 * @property Carbon|null $created_at
 */
class AuditEvent extends Model
{
    /** @use HasFactory<AuditEventFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'actor_id',
        'actor_name',
        'action',
        'entity_type',
        'entity_id',
        'before_json',
        'after_json',
        'ip_address',
        'user_agent',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'before_json' => 'array',
            'after_json' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /** The audit log is append-only. Query-builder writes skip these hooks: never use them here. */
    protected static function booted(): void
    {
        $refuse = fn () => throw new \LogicException('Audit events are append-only.');

        static::updating($refuse);
        static::deleting($refuse);
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    protected static function newFactory(): AuditEventFactory
    {
        return AuditEventFactory::new();
    }
}
