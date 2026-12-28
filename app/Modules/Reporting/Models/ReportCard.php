<?php

namespace App\Modules\Reporting\Models;

use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Student;
use App\Modules\Reporting\Factories\ReportCardFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One version of one pupil's card for a level term. The payload holds names, marks and comments: it is hidden from array and JSON output
 * so it cannot leak through a response or a log by accident.
 *
 * @property array<string, mixed> $payload
 * @property string $data_hash
 * @property bool $provisional
 * @property string $render_state
 * @property string|null $failure_code
 */
class ReportCard extends Model
{
    /** @use HasFactory<ReportCardFactory> */
    use HasFactory;

    protected $fillable = [
        'uuid', 'student_id', 'level_term_id', 'template_id', 'template_version', 'version', 'status', 'provisional', 'render_state',
        'failure_code', 'payload', 'data_hash', 'printed_on', 'pdf_path', 'generated_by',
        'approved_by', 'approved_at', 'published_by', 'published_at', 'reversed_by', 'reversed_at', 'stale_at', 'last_reason',
    ];

    /** Statuses a parent may read (the latest of these per pupil and term). */
    public const LIVE = ['published', 'sent'];

    /** Statuses the card lock honours: the pupil's comments and ratings are refused while the latest version is in one of them. */
    public const LOCKING = ['approved', 'published', 'sent'];

    protected $hidden = ['payload', 'last_reason'];

    protected function casts(): array
    {
        return [
            'payload' => 'array', 'provisional' => 'boolean', 'printed_on' => 'date', 'version' => 'integer', 'template_version' => 'integer',
            'approved_at' => 'datetime', 'published_at' => 'datetime', 'reversed_at' => 'datetime', 'stale_at' => 'datetime',
        ];
    }

    /**
     * Something that feeds this pupil's card changed (a mark correction, a newer version): every approved or published row of the pupil and term
     * needs re-approval. The parent keeps reading the published version until a head approves and publishes the new one.
     */
    public static function flagStale(int $studentId, int $levelTermId): void
    {
        self::where('student_id', $studentId)->where('level_term_id', $levelTermId)->whereIn('status', self::LOCKING)->whereNull('stale_at')->update(['stale_at' => now()]);
    }

    /** Only a card made from released results can ever be approved (4d reads this). */
    public function isApprovable(): bool
    {
        return ! $this->provisional && $this->render_state === 'ready' && $this->status === 'draft';
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<LevelTerm, $this> */
    public function levelTerm(): BelongsTo
    {
        return $this->belongsTo(LevelTerm::class);
    }

    /** @return BelongsTo<ReportTemplate, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(ReportTemplate::class, 'template_id');
    }

    protected static function newFactory(): ReportCardFactory
    {
        return ReportCardFactory::new();
    }
}
