<?php

namespace App\Modules\Assessment\Models;

use App\Modules\Assessment\Factories\GradeScaleFactory;
use App\Modules\Assessment\Models\Concerns\Immutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GradeScale extends Model
{
    /** @use HasFactory<GradeScaleFactory> */
    use HasFactory;

    use Immutable;

    protected $fillable = ['section_id', 'name', 'version'];

    /** @return HasMany<GradeScaleBand, $this> */
    public function bands(): HasMany
    {
        return $this->hasMany(GradeScaleBand::class);
    }

    public function sectionId(): int
    {
        return (int) $this->section_id;
    }

    protected static function newFactory(): GradeScaleFactory
    {
        return GradeScaleFactory::new();
    }
}
