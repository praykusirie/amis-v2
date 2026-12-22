<?php

namespace App\Modules\Core\Models;

use App\Models\User;
use App\Modules\Assessment\Models\ResultRelease;
use App\Modules\Core\Factories\LevelTermFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property Carbon|null $unlock_until
 * @property bool|null $section_frozen set by ResultsDataset only
 */
class LevelTerm extends Model
{
    /** @use HasFactory<LevelTermFactory> */
    use HasFactory;

    /** Primary assessment periods in the order they open; each keeps the earlier ones open. */
    public const ASSESSMENT_PERIODS = ['monthly', 'midterm', 'endterm'];

    protected $fillable = [
        'term_id',
        'level',
        'status',
        'is_locked',
        'results_released',
        'allow_edit',
        'unlock_until',
        'current_assessment',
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

    /** @return HasMany<ResultRelease, $this> */
    public function releases(): HasMany
    {
        return $this->hasMany(ResultRelease::class);
    }

    /** @return BelongsTo<User, $this> */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** Open strictly before unlock_until (stored in UTC); allow_edit on its own opens nothing. */
    public function isEditWindowOpen(): bool
    {
        return $this->unlock_until !== null && $this->unlock_until->isFuture();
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
