<?php

namespace App\Modules\Assessment\Models;

use App\Models\User;
use App\Modules\Assessment\Factories\ResultCorrectionFactory;
use App\Modules\Assessment\Models\Concerns\Immutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Why a snapshot version exists beyond version 1, and which component marks changed (old and new, for staff only).
 * Parents never read this table.
 */
class ResultCorrection extends Model
{
    /** @use HasFactory<ResultCorrectionFactory> */
    use HasFactory;

    use Immutable;

    protected $fillable = ['result_snapshot_id', 'reason', 'changes', 'corrected_by'];

    protected $casts = ['changes' => 'array'];

    protected static function newFactory(): ResultCorrectionFactory
    {
        return ResultCorrectionFactory::new();
    }

    /** @return BelongsTo<ResultSnapshot, $this> */
    public function snapshot(): BelongsTo
    {
        return $this->belongsTo(ResultSnapshot::class, 'result_snapshot_id');
    }

    /** @return BelongsTo<User, $this> */
    public function correctedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'corrected_by');
    }
}
