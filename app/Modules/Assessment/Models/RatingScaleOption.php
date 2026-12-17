<?php

namespace App\Modules\Assessment\Models;

use App\Modules\Assessment\Factories\RatingScaleOptionFactory;
use App\Modules\Assessment\Models\Concerns\Immutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RatingScaleOption extends Model
{
    /** @use HasFactory<RatingScaleOptionFactory> */
    use HasFactory;

    use Immutable;

    protected $fillable = ['rating_scale_id', 'label', 'description', 'legend', 'sort'];

    protected static function newFactory(): RatingScaleOptionFactory
    {
        return RatingScaleOptionFactory::new();
    }
}
