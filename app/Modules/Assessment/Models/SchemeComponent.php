<?php

namespace App\Modules\Assessment\Models;

use App\Modules\Assessment\Factories\SchemeComponentFactory;
use App\Modules\Assessment\Models\Concerns\Immutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SchemeComponent extends Model
{
    /** @use HasFactory<SchemeComponentFactory> */
    use HasFactory;

    use Immutable;

    protected $fillable = ['scheme_version_id', 'key', 'label', 'group_key', 'weight', 'sort', 'opens_window'];

    protected $casts = ['weight' => 'decimal:2'];

    /** @return BelongsTo<SchemeVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(SchemeVersion::class, 'scheme_version_id');
    }

    protected static function newFactory(): SchemeComponentFactory
    {
        return SchemeComponentFactory::new();
    }
}
