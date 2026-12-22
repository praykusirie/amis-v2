<?php

namespace App\Modules\Assessment\Models;

use App\Models\User;
use App\Modules\Assessment\Factories\ResultReleaseFactory;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Section;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Whether one section's results of one level term are out. Guardians may read a section only while visible():
 * the freeze has finished (status released) and nobody has withdrawn it. Snapshots are never touched by a withdrawal.
 *
 * @property Carbon|null $released_at
 * @property Carbon|null $withdrawn_at
 */
class ResultRelease extends Model
{
    /** @use HasFactory<ResultReleaseFactory> */
    use HasFactory;

    protected $fillable = [
        'level_term_id', 'section_id', 'status', 'released_by', 'released_at', 'pupils_total', 'pupils_done',
        'snapshots_written', 'skipped_not_calculable', 'withdrawn_at', 'withdrawn_by', 'withdraw_reason',
    ];

    protected function casts(): array
    {
        return ['released_at' => 'datetime', 'withdrawn_at' => 'datetime'];
    }

    /**
     * @param  Builder<ResultRelease>  $query
     * @return Builder<ResultRelease>
     */
    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('status', 'released')->whereNull('withdrawn_at');
    }

    public function isVisible(): bool
    {
        return $this->status === 'released' && $this->withdrawn_at === null;
    }

    /** @return BelongsTo<LevelTerm, $this> */
    public function levelTerm(): BelongsTo
    {
        return $this->belongsTo(LevelTerm::class);
    }

    /** @return BelongsTo<Section, $this> */
    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    /** @return BelongsTo<User, $this> */
    public function releasedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'released_by');
    }

    protected static function newFactory(): ResultReleaseFactory
    {
        return ResultReleaseFactory::new();
    }
}
