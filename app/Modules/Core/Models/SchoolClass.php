<?php

namespace App\Modules\Core\Models;

use App\Modules\Core\Factories\SchoolClassFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SchoolClass extends Model
{
    /** @use HasFactory<SchoolClassFactory> */
    use HasFactory;

    protected $table = 'classes';

    protected $fillable = [
        'year_group_id',
        'stream',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<YearGroup, $this> */
    public function yearGroup(): BelongsTo
    {
        return $this->belongsTo(YearGroup::class);
    }

    public function getDisplayNameAttribute(): string
    {
        $yg = $this->yearGroup;
        if ($this->stream === null) {
            return $yg->name;
        }

        return $yg->separate_stream
            ? "{$yg->name} {$this->stream}"
            : "{$yg->name}{$this->stream}";
    }

    protected static function newFactory(): SchoolClassFactory
    {
        return SchoolClassFactory::new();
    }
}
