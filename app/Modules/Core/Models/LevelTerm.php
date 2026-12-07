<?php

namespace App\Modules\Core\Models;

use App\Models\User;
use App\Modules\Core\Factories\LevelTermFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property Carbon|null $unlock_until
 */
class LevelTerm extends Model
{
    /** @use HasFactory<LevelTermFactory> */
    use HasFactory;

    protected $fillable = [
        'term_id',
        'level',
        'status',
        'is_locked',
        'results_released',
        'allow_edit',
        'unlock_until',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'is_locked' => 'boolean',
            'results_released' => 'boolean',
            'allow_edit' => 'boolean',
            'unlock_until' => 'datetime',
        ];
    }

    /** @return BelongsTo<Term, $this> */
    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    /** @return BelongsTo<User, $this> */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function isEditWindowOpen(): bool
    {
        return $this->allow_edit
            || ($this->unlock_until !== null && $this->unlock_until->isFuture());
    }

    public function isEditBlocked(): bool
    {
        return $this->status === 'closed' && ! $this->isEditWindowOpen();
    }

    protected static function newFactory(): LevelTermFactory
    {
        return LevelTermFactory::new();
    }
}
