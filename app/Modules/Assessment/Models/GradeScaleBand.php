<?php

namespace App\Modules\Assessment\Models;

use App\Modules\Assessment\Factories\GradeScaleBandFactory;
use App\Modules\Assessment\Models\Concerns\Immutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class GradeScaleBand extends Model
{
    /** @use HasFactory<GradeScaleBandFactory> */
    use HasFactory;

    use Immutable;

    protected $fillable = ['grade_scale_id', 'label', 'min_score', 'descriptor'];

    protected $casts = ['min_score' => 'decimal:2'];

    protected static function newFactory(): GradeScaleBandFactory
    {
        return GradeScaleBandFactory::new();
    }
}
