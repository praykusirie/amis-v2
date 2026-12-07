<?php

namespace App\Modules\Core\Models;

use App\Modules\Core\Factories\SectionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Section extends Model
{
    /** @use HasFactory<SectionFactory> */
    use HasFactory;

    protected $fillable = [
        'code',
        'name',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<YearGroup, $this> */
    public function yearGroups(): HasMany
    {
        return $this->hasMany(YearGroup::class);
    }

    protected static function newFactory(): SectionFactory
    {
        return SectionFactory::new();
    }
}
