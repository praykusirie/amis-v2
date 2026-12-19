<?php

namespace App\Modules\Assessment\Models;

use App\Modules\Assessment\Factories\SchemeSkillCategoryFactory;
use App\Modules\Assessment\Models\Concerns\Immutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SchemeSkillCategory extends Model
{
    /** @use HasFactory<SchemeSkillCategoryFactory> */
    use HasFactory;

    use Immutable;

    protected $fillable = ['scheme_version_id', 'name', 'sort'];

    /** @return BelongsTo<SchemeVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(SchemeVersion::class, 'scheme_version_id');
    }

    protected static function newFactory(): SchemeSkillCategoryFactory
    {
        return SchemeSkillCategoryFactory::new();
    }
}
