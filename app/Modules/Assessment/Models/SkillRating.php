<?php

namespace App\Modules\Assessment\Models;

use App\Models\User;
use App\Modules\Assessment\Factories\SkillRatingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SkillRating extends Model
{
    /** @use HasFactory<SkillRatingFactory> */
    use HasFactory;

    protected $fillable = ['student_id', 'competency_id', 'level_term_id', 'rating_option_id', 'version', 'entered_by'];

    /** @return BelongsTo<SchemeSkillCompetency, $this> */
    public function competency(): BelongsTo
    {
        return $this->belongsTo(SchemeSkillCompetency::class, 'competency_id');
    }

    /** @return BelongsTo<User, $this> */
    public function enteredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by');
    }

    protected static function newFactory(): SkillRatingFactory
    {
        return SkillRatingFactory::new();
    }
}
