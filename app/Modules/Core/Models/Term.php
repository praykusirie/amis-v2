<?php

namespace App\Modules\Core\Models;

use App\Modules\Core\Factories\TermFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property Carbon $start_date
 * @property Carbon $end_date
 */
class Term extends Model
{
    /** @use HasFactory<TermFactory> */
    use HasFactory;

    protected $fillable = [
        'academic_year_id',
        'name',
        'sort_order',
        'start_date',
        'end_date',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'sort_order' => 'integer',
        ];
    }

    /** @return BelongsTo<AcademicYear, $this> */
    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    /** @return HasMany<LevelTerm, $this> */
    public function levelTerms(): HasMany
    {
        return $this->hasMany(LevelTerm::class);
    }

    /**
     * Sorts terms across academic years.
     *
     * @return array{string, int}
     */
    public function calendarKey(AcademicYear $year): array
    {
        return [$year->start_date->toDateString(), (int) $this->sort_order];
    }

    protected static function newFactory(): TermFactory
    {
        return TermFactory::new();
    }
}
