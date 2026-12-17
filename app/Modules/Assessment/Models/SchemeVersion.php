<?php

namespace App\Modules\Assessment\Models;

use App\Modules\Assessment\Factories\SchemeVersionFactory;
use App\Modules\Assessment\Models\Concerns\Immutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SchemeVersion extends Model
{
    /** @use HasFactory<SchemeVersionFactory> */
    use HasFactory;

    use Immutable;

    protected $fillable = ['assessment_scheme_id', 'version', 'grade_scale_id', 'rating_scale_id', 'missing_policy', 'rounding_steps', 'window_rule', 'created_by'];

    protected $casts = ['rounding_steps' => 'array'];

    /** @return BelongsTo<AssessmentScheme, $this> */
    public function scheme(): BelongsTo
    {
        return $this->belongsTo(AssessmentScheme::class, 'assessment_scheme_id');
    }

    /** @return BelongsTo<GradeScale, $this> */
    public function gradeScale(): BelongsTo
    {
        return $this->belongsTo(GradeScale::class);
    }

    /** @return BelongsTo<RatingScale, $this> */
    public function ratingScale(): BelongsTo
    {
        return $this->belongsTo(RatingScale::class);
    }

    /** @return HasMany<SchemeComponent, $this> */
    public function components(): HasMany
    {
        return $this->hasMany(SchemeComponent::class);
    }

    /** @return HasMany<SchemeReportSubject, $this> */
    public function reportSubjects(): HasMany
    {
        return $this->hasMany(SchemeReportSubject::class);
    }

    protected static function newFactory(): SchemeVersionFactory
    {
        return SchemeVersionFactory::new();
    }
}
