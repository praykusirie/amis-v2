<?php

namespace App\Modules\Core\Models;

use App\Modules\Core\Factories\SchoolClassFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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

    /**
     * Narrow a list to one section; null or 0 means no filter.
     *
     * @param  Builder<SchoolClass>  $query
     */
    public function scopeInSection(Builder $query, ?int $sectionId): void
    {
        if ($sectionId) {
            $query->whereHas('yearGroup', fn (Builder $q) => $q->where('section_id', $sectionId));
        }
    }

    /** @return BelongsTo<YearGroup, $this> */
    public function yearGroup(): BelongsTo
    {
        return $this->belongsTo(YearGroup::class);
    }

    /** @return HasMany<ClassStaff, $this> */
    public function classStaff(): HasMany
    {
        return $this->hasMany(ClassStaff::class, 'class_id');
    }

    /** @return HasMany<TeacherAssignment, $this> */
    public function teacherAssignments(): HasMany
    {
        return $this->hasMany(TeacherAssignment::class, 'class_id');
    }

    /** @return HasMany<StudentSubject, $this> */
    public function studentSubjects(): HasMany
    {
        return $this->hasMany(StudentSubject::class, 'class_id');
    }

    /**
     * Pages read display_name on every nested class. It is added whenever the year group is
     * loaded; it never lazy-loads it, so serializing a bare class cannot throw or query.
     *
     * @return array<string, mixed>
     */
    public function attributesToArray(): array
    {
        $attributes = parent::attributesToArray();
        if ($this->relationLoaded('yearGroup')) {
            $attributes['display_name'] = $this->display_name;
        }

        return $attributes;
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
