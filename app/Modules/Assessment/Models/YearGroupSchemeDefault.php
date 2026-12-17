<?php

namespace App\Modules\Assessment\Models;

use App\Modules\Assessment\Factories\YearGroupSchemeDefaultFactory;
use App\Modules\Core\Models\YearGroup;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class YearGroupSchemeDefault extends Model
{
    /** @use HasFactory<YearGroupSchemeDefaultFactory> */
    use HasFactory;

    protected $fillable = ['year_group_id', 'entry_kind', 'assessment_scheme_id'];

    /** @return BelongsTo<YearGroup, $this> */
    public function yearGroup(): BelongsTo
    {
        return $this->belongsTo(YearGroup::class);
    }

    /** @return BelongsTo<AssessmentScheme, $this> */
    public function scheme(): BelongsTo
    {
        return $this->belongsTo(AssessmentScheme::class, 'assessment_scheme_id');
    }

    public function sectionId(): int
    {
        return (int) $this->yearGroup->section_id;
    }

    protected static function newFactory(): YearGroupSchemeDefaultFactory
    {
        return YearGroupSchemeDefaultFactory::new();
    }
}
