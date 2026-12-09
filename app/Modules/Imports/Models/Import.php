<?php

namespace App\Modules\Imports\Models;

use App\Models\User;
use App\Modules\Imports\Factories\ImportFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property array<string, mixed>|null $options
 * @property array<string, mixed>|null $totals
 */
class Import extends Model
{
    /** @use HasFactory<ImportFactory> */
    use HasFactory;

    protected $fillable = [
        'type',
        'user_id',
        'original_filename',
        'stored_path',
        'status',
        'options',
        'totals',
        'completed_at',
        'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'options' => 'array',
            'totals' => 'array',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<ImportRow, $this> */
    public function rows(): HasMany
    {
        return $this->hasMany(ImportRow::class);
    }

    protected static function newFactory(): ImportFactory
    {
        return ImportFactory::new();
    }
}
