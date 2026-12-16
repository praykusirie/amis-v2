<?php

namespace App\Modules\Core\Models;

use App\Models\User;
use App\Modules\Core\Factories\SectionFactory;
use Illuminate\Database\Eloquent\Builder;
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

    /**
     * Sections the viewer may pick in a filter: all for admins, otherwise their scoped sections.
     *
     * @param  Builder<Section>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (! $user->hasRole(['super_admin', 'admin'])) {
            $query->whereIn('sections.id', $user->scopedSections()->pluck('sections.id'));
        }
    }

    protected static function newFactory(): SectionFactory
    {
        return SectionFactory::new();
    }
}
