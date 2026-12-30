<?php

namespace App\Modules\Planning\Models;

use App\Models\User;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\Term;
use App\Modules\Planning\Factories\SchemeRowFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One line of a scheme of work: a whole week (day_no 0, secondary) or one day (day_no 1 to 5, primary) for one class, subject and term.
 * Every teacher assigned to the class and subject edits the same rows; `version` stops one from overwriting another.
 *
 * @property int $id
 * @property int $academic_year_id
 * @property int $term_id
 * @property int $class_id
 * @property int $subject_id
 * @property int $week_no
 * @property int $day_no
 * @property Carbon|null $week_start
 * @property Carbon|null $week_end
 * @property string $row_type
 * @property string $status
 * @property int $owner_id
 * @property int|null $updated_by
 * @property int $version
 */
class SchemeRow extends Model
{
    /** @use HasFactory<SchemeRowFactory> */
    use HasFactory;

    protected $table = 'schemes_of_work';

    public const STATUSES = ['draft', 'submitted', 'approved', 'rejected'];

    public const ROW_TYPES = ['teaching', 'assessment', 'break', 'holiday'];

    /** The text a teacher writes. The only columns a save may touch besides the two free dates and the row type. */
    public const TEXT_FIELDS = ['topic', 'subtopic', 'objective', 'activities', 'resources', 'assessment_notes', 'reflection'];

    /** Rows that count toward "missing" and coverage. Assessment, break and holiday rows never do. */
    public const COUNTED_TYPES = ['teaching'];

    protected $fillable = [
        'academic_year_id', 'term_id', 'class_id', 'subject_id', 'week_no', 'day_no', 'week_start', 'week_end', 'row_type',
        'topic', 'subtopic', 'objective', 'activities', 'resources', 'assessment_notes', 'reflection',
        'status', 'submitted_at', 'decided_by', 'decided_at', 'decision_note', 'owner_id', 'created_by', 'updated_by', 'version',
    ];

    protected function casts(): array
    {
        return ['week_start' => 'date', 'week_end' => 'date', 'submitted_at' => 'datetime', 'decided_at' => 'datetime'];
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

    /** @return BelongsTo<Term, $this> */
    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    protected static function newFactory(): SchemeRowFactory
    {
        return SchemeRowFactory::new();
    }
}
