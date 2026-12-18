<?php

namespace App\Modules\Assessment\Models;

use App\Models\User;
use App\Modules\Assessment\Factories\CpaRatingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CpaRating extends Model
{
    /** @use HasFactory<CpaRatingFactory> */
    use HasFactory;

    protected $fillable = ['student_id', 'criterion_id', 'level_term_id', 'rating_option_id', 'version', 'entered_by'];

    /** @return BelongsTo<SchemeCpaCriterion, $this> */
    public function criterion(): BelongsTo
    {
        return $this->belongsTo(SchemeCpaCriterion::class, 'criterion_id');
    }

    /** @return BelongsTo<User, $this> */
    public function enteredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by');
    }

    protected static function newFactory(): CpaRatingFactory
    {
        return CpaRatingFactory::new();
    }
}
