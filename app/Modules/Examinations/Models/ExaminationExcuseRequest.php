<?php

namespace App\Modules\Examinations\Models;

use App\Models\User;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Examinations\Factories\ExaminationExcuseRequestFactory;
use App\Modules\Examinations\Support\ExamAccess;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A teacher asks to send one paper after a window has closed. Approved, it admits one paper, within its window's academic year.
 *
 * @property int $id
 * @property int $window_id
 * @property int $academic_year_id
 * @property int $teacher_id
 * @property int $class_id
 * @property int $subject_id
 * @property string $reason
 * @property string $status
 * @property string|null $review_note
 * @property Carbon|null $used_at
 */
class ExaminationExcuseRequest extends Model
{
    /** @use HasFactory<ExaminationExcuseRequestFactory> */
    use HasFactory;

    protected $fillable = [
        'window_id', 'academic_year_id', 'term_id', 'teacher_id', 'class_id', 'subject_id', 'reason', 'status', 'reviewed_by', 'reviewed_at', 'review_note', 'used_at',
    ];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime', 'used_at' => 'datetime'];
    }

    /** Approved but not used before its window's academic year ended: it admits nothing any more. */
    public function expired(): bool
    {
        return $this->status === 'approved' && $this->used_at === null && $this->academic_year_id !== ExamAccess::currentYearId();
    }

    /** @return BelongsTo<ExaminationWindow, $this> */
    public function window(): BelongsTo
    {
        return $this->belongsTo(ExaminationWindow::class, 'window_id');
    }

    /** @return BelongsTo<User, $this> */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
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

    protected static function newFactory(): ExaminationExcuseRequestFactory
    {
        return ExaminationExcuseRequestFactory::new();
    }
}
