<?php

namespace App\Modules\Assessment\Models;

use App\Modules\Assessment\Factories\RatingScaleFactory;
use App\Modules\Assessment\Models\Concerns\Immutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RatingScale extends Model
{
    /** @use HasFactory<RatingScaleFactory> */
    use HasFactory;

    use Immutable;

    protected $fillable = ['section_id', 'name', 'version'];

    /** @return HasMany<RatingScaleOption, $this> */
    public function options(): HasMany
    {
        return $this->hasMany(RatingScaleOption::class);
    }

    public function sectionId(): int
    {
        return (int) $this->section_id;
    }

    protected static function newFactory(): RatingScaleFactory
    {
        return RatingScaleFactory::new();
    }
}
