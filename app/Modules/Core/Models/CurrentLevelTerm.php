<?php

namespace App\Modules\Core\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CurrentLevelTerm extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'level';

    protected $keyType = 'string';

    protected $fillable = ['level', 'level_term_id'];

    /** @return BelongsTo<LevelTerm, $this> */
    public function levelTerm(): BelongsTo
    {
        return $this->belongsTo(LevelTerm::class, 'level_term_id');
    }
}
