<?php

namespace App\Modules\Assessment\Models;

use App\Modules\Assessment\Factories\LevelTermSchemeFactory;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\YearGroup;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LevelTermScheme extends Model
{
    /** @use HasFactory<LevelTermSchemeFactory> */
    use HasFactory;

    protected $fillable = ['level_term_id', 'year_group_id', 'entry_kind', 'scheme_version_id', 'locked_at'];

    protected $casts = ['locked_at' => 'datetime'];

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

    public function sectionId(): int
    {
        return (int) $this->yearGroup->section_id;
    }

    protected static function newFactory(): LevelTermSchemeFactory
    {
        return LevelTermSchemeFactory::new();
    }
}
