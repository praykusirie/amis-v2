<?php

namespace App\Modules\Assessment\Models;

use App\Modules\Assessment\Factories\AssessmentSchemeFactory;
use App\Modules\Assessment\Models\Concerns\Immutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AssessmentScheme extends Model
{
    /** @use HasFactory<AssessmentSchemeFactory> */
    use HasFactory;

    use Immutable;

    protected $fillable = ['section_id', 'name', 'result_type'];

    /** @return HasMany<SchemeVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(SchemeVersion::class);
    }

    public function sectionId(): int
    {
        return (int) $this->section_id;
    }

    protected static function newFactory(): AssessmentSchemeFactory
    {
        return AssessmentSchemeFactory::new();
    }
}
