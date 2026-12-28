<?php

namespace App\Modules\Reporting\Models;

use App\Models\User;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Reporting\Factories\ReportCardBatchFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One class run of card generation. Counts and codes only: no names, marks or comments live here.
 *
 * @property string $status
 * @property int $total
 * @property int $done
 * @property int $failed
 * @property int $cursor
 * @property string|null $zip_path
 * @property Carbon|null $zip_expires_at
 */
class ReportCardBatch extends Model
{
    /** @use HasFactory<ReportCardBatchFactory> */
    use HasFactory;

    /** A batch whose worker died stays "running"; after this many minutes a retry may pick it up (same rule as the release freeze). */
    public const STALE_MINUTES = 10;

    public const ZIP_DAYS = 7;

    protected $fillable = [
        'uuid', 'class_id', 'section_id', 'level_term_id', 'scope', 'requested_by', 'status', 'failure_code', 'total', 'done', 'failed', 'cursor',
        'zip_path', 'zip_files', 'zip_drafts', 'zip_expires_at', 'started_at', 'finished_at',
    ];

    protected function casts(): array
    {
        return ['zip_expires_at' => 'datetime', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function isActive(): bool
    {
        return in_array($this->status, ['queued', 'running'], true);
    }

    public function isStale(): bool
    {
        return $this->isActive() && $this->updated_at->lt(now()->subMinutes(self::STALE_MINUTES));
    }

    public function zipAvailable(): bool
    {
        return $this->zip_path !== null && $this->zip_expires_at !== null && $this->zip_expires_at->isFuture();
    }

    /** @return BelongsTo<SchoolClass, $this> */
    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    /** @return BelongsTo<LevelTerm, $this> */
    public function levelTerm(): BelongsTo
    {
        return $this->belongsTo(LevelTerm::class);
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** @return HasMany<ReportCardBatchItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(ReportCardBatchItem::class, 'batch_id');
    }

    protected static function newFactory(): ReportCardBatchFactory
    {
        return ReportCardBatchFactory::new();
    }
}
