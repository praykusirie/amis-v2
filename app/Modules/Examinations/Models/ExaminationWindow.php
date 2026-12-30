<?php

namespace App\Modules\Examinations\Models;

use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Term;
use App\Modules\Examinations\Factories\ExaminationWindowFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The period in which teachers of one section may submit exam papers. Times are stored in UTC and typed and shown in school time.
 *
 * @property int $id
 * @property int $academic_year_id
 * @property int $term_id
 * @property int $section_id
 * @property string $title
 * @property Carbon $opens_at
 * @property Carbon $closes_at
 * @property string $status
 * @property int|null $created_by
 */
class ExaminationWindow extends Model
{
    /** @use HasFactory<ExaminationWindowFactory> */
    use HasFactory;

    public const TZ = 'Africa/Dar_es_Salaam';

    protected $fillable = ['academic_year_id', 'term_id', 'section_id', 'title', 'opens_at', 'closes_at', 'status', 'created_by', 'updated_by'];

    protected function casts(): array
    {
        return ['opens_at' => 'datetime', 'closes_at' => 'datetime'];
    }

    public function accepting(): bool
    {
        return $this->state() === 'open';
    }

    /** closed (by hand or by time), upcoming or open. */
    public function state(): string
    {
        return match (true) {
            $this->status === 'closed' || $this->closes_at->isPast() => 'closed',
            $this->opens_at->isFuture() => 'upcoming',
            default => 'open',
        };
    }

    public function countdown(): string
    {
        $left = fn (Carbon $to): string => now()->diffForHumans($to, ['syntax' => Carbon::DIFF_ABSOLUTE, 'parts' => 1]);

        return match ($this->state()) {
            'open' => 'Closes in '.$left($this->closes_at),
            'upcoming' => 'Opens in '.$left($this->opens_at),
            default => 'Closed',
        };
    }

    /** @return BelongsTo<Section, $this> */
    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    /** @return BelongsTo<Term, $this> */
    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    protected static function newFactory(): ExaminationWindowFactory
    {
        return ExaminationWindowFactory::new();
    }
}
