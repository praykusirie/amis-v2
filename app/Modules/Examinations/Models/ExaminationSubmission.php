<?php

namespace App\Modules\Examinations\Models;

use App\Models\User;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Examinations\Factories\ExaminationSubmissionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One paper to be printed: an exam (reviewed first) or a worksheet. The file path never leaves the server.
 *
 * @property int $id
 * @property string $uuid
 * @property int|null $window_id
 * @property int|null $excuse_request_id
 * @property int|null $revision_of
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property string|null $reviewer_comment
 * @property int $academic_year_id
 * @property int $term_id
 * @property int $class_id
 * @property int $subject_id
 * @property string $document_type
 * @property string $title
 * @property string $file_path
 * @property string $original_filename
 * @property string $file_mime
 * @property int $file_size
 * @property int $copies_required
 * @property string|null $printing_instructions
 * @property Carbon $needed_by
 * @property string $status
 * @property int $submitted_by
 * @property int $print_count
 * @property int|null $copies_printed
 * @property string|null $print_batch
 * @property int|null $printed_by
 * @property Carbon|null $printed_at
 * @property Carbon $created_at
 */
class ExaminationSubmission extends Model
{
    /** @use HasFactory<ExaminationSubmissionFactory> */
    use HasFactory;

    public const STATUSES = ['submitted', 'approved', 'rejected', 'printed'];

    protected $fillable = [
        'uuid', 'window_id', 'excuse_request_id', 'academic_year_id', 'term_id', 'class_id', 'subject_id', 'document_type', 'title', 'file_path', 'original_filename',
        'file_mime', 'file_size', 'copies_required', 'printing_instructions', 'needed_by', 'status', 'submitted_by', 'reviewed_by', 'reviewed_at',
        'reviewer_comment', 'approved_at', 'printed_by', 'printed_at', 'revision_of', 'print_batch', 'copies_printed', 'print_count',
    ];

    protected $hidden = ['file_path'];

    protected function casts(): array
    {
        return [
            'needed_by' => 'date:Y-m-d', 'reviewed_at' => 'datetime', 'approved_at' => 'datetime', 'printed_at' => 'datetime',
            'file_size' => 'integer', 'copies_required' => 'integer', 'copies_printed' => 'integer', 'print_count' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function sectionId(): int
    {
        return (int) $this->loadMissing('schoolClass.yearGroup')->schoolClass->yearGroup->section_id;
    }

    /** @return BelongsTo<SchoolClass, $this> */
    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** @return BelongsTo<User, $this> */
    public function printer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'printed_by');
    }

    /** @return BelongsTo<User, $this> */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    protected static function newFactory(): ExaminationSubmissionFactory
    {
        return ExaminationSubmissionFactory::new();
    }
}
