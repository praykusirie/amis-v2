<?php

namespace App\Modules\Assessment\Models;

use App\Modules\Assessment\Factories\LevelTermSchemeFactory;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\YearGroup;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class LevelTermScheme extends Model
{
    /** @use HasFactory<LevelTermSchemeFactory> */
    use HasFactory;

    protected $fillable = ['level_term_id', 'year_group_id', 'entry_kind', 'scheme_version_id', 'source'];

    protected $casts = ['locked_at' => 'datetime'];

    /** Once marks exist the link is fixed for good: nobody may move or remove it. */
    protected static function booted(): void
    {
        $refuse = function (LevelTermScheme $link): void {
            if ($link->getRawOriginal('locked_at') !== null) {
                throw new LogicException('This term link is locked: marks have been entered under it.');
            }
        };

        static::updating($refuse);
        static::deleting($refuse);
    }

    /** @return BelongsTo<LevelTerm, $this> */
    public function levelTerm(): BelongsTo
    {
        return $this->belongsTo(LevelTerm::class);
    }

    /** @return BelongsTo<YearGroup, $this> */
    public function yearGroup(): BelongsTo
    {
        return $this->belongsTo(YearGroup::class);
    }

    /** @return BelongsTo<SchemeVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(SchemeVersion::class, 'scheme_version_id');
    }

    /** @return array<string, mixed> */
    public function auditRow(): array
    {
        return $this->only(['id', 'level_term_id', 'year_group_id', 'entry_kind', 'scheme_version_id']);
    }

    public function sectionId(): int
    {
        return (int) $this->yearGroup->section_id;
    }

    protected static function newFactory(): LevelTermSchemeFactory
    {
        return LevelTermSchemeFactory::new();
    }
}
