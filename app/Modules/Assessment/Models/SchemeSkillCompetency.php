<?php

namespace App\Modules\Assessment\Models;

use App\Modules\Assessment\Factories\SchemeSkillCompetencyFactory;
use App\Modules\Assessment\Models\Concerns\Immutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SchemeSkillCompetency extends Model
{
    /** @use HasFactory<SchemeSkillCompetencyFactory> */
    use HasFactory;

    use Immutable;

    protected $fillable = ['scheme_version_id', 'category_id', 'legacy_name', 'report_label', 'sort'];

    /** @return BelongsTo<SchemeVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(SchemeVersion::class, 'scheme_version_id');
    }

    /** @return BelongsTo<SchemeSkillCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(SchemeSkillCategory::class, 'category_id');
    }

    protected static function newFactory(): SchemeSkillCompetencyFactory
    {
        return SchemeSkillCompetencyFactory::new();
    }
}
