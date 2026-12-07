<?php

namespace App\Modules\Core\Models;

use App\Modules\Core\Factories\YearGroupFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class YearGroup extends Model
{
    /** @use HasFactory<YearGroupFactory> */
    use HasFactory;

    protected $fillable = [
        'section_id',
        'name',
        'separate_stream',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'separate_stream' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Section, $this> */
    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    /** @return HasMany<SchoolClass, $this> */
    public function classes(): HasMany
    {
        return $this->hasMany(SchoolClass::class);
    }

    protected static function newFactory(): YearGroupFactory
    {
        return YearGroupFactory::new();
    }
}
