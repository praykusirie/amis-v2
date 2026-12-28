<?php

namespace App\Modules\Reporting\Models;

use App\Modules\Core\Models\Student;
use App\Modules\Reporting\Factories\ReportCardBatchItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What happened to one pupil's card in a batch. `state` is pending, done or failed; a failure keeps a short code only.
 *
 * @property string $state
 * @property string|null $failure_code
 * @property bool $unchanged
 */
class ReportCardBatchItem extends Model
{
    /** @use HasFactory<ReportCardBatchItemFactory> */
    use HasFactory;

    protected $fillable = ['batch_id', 'student_id', 'report_card_id', 'state', 'failure_code', 'unchanged'];

    protected function casts(): array
    {
        return ['unchanged' => 'boolean'];
    }

    /** @return BelongsTo<ReportCardBatch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(ReportCardBatch::class, 'batch_id');
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<ReportCard, $this> */
    public function card(): BelongsTo
    {
        return $this->belongsTo(ReportCard::class, 'report_card_id');
    }

    protected static function newFactory(): ReportCardBatchItemFactory
    {
        return ReportCardBatchItemFactory::new();
    }
}
