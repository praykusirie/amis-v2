<?php

namespace App\Modules\Assessment\Models;

use App\Models\User;
use App\Modules\Assessment\Factories\NumericScoreFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NumericScore extends Model
{
    /** @use HasFactory<NumericScoreFactory> */
    use HasFactory;

    protected $fillable = ['student_id', 'subject_id', 'level_term_id', 'scheme_component_id', 'value', 'status', 'version', 'entered_by'];

    protected $casts = ['value' => 'decimal:2'];

    /** @return BelongsTo<SchemeComponent, $this> */
    public function component(): BelongsTo
    {
        return $this->belongsTo(SchemeComponent::class, 'scheme_component_id');
    }

    /** @return BelongsTo<User, $this> */
    public function enteredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by');
    }

    protected static function newFactory(): NumericScoreFactory
    {
        return NumericScoreFactory::new();
    }
}
