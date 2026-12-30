<?php

namespace App\Modules\Homework\Models;

use App\Models\User;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\Term;
use App\Modules\Homework\Factories\HomeworkPostFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One homework or worksheet post for a class and subject. Parents reach it only through the pupils it targets (HomeworkTargets).
 * Withdrawing keeps the row and the files; nothing is hard deleted.
 *
 * @property int $id
 * @property string $uuid
 * @property int $academic_year_id
 * @property int $term_id
 * @property int $class_id
 * @property int $subject_id
 * @property int $posted_by
 * @property string $kind
 * @property string $title
 * @property string|null $instructions
 * @property Carbon|null $due_date
 * @property string $status
 * @property int|null $withdrawn_by
 * @property Carbon|null $withdrawn_at
 * @property string|null $withdraw_reason
 * @property int $version
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class HomeworkPost extends Model
{
    /** @use HasFactory<HomeworkPostFactory> */
    use HasFactory;

    public const KINDS = ['homework', 'worksheet'];

    protected $fillable = [
        'uuid', 'academic_year_id', 'term_id', 'class_id', 'subject_id', 'posted_by', 'kind', 'title', 'instructions', 'due_date',
        'status', 'withdrawn_by', 'withdrawn_at', 'withdraw_reason', 'version',
    ];

    protected function casts(): array
    {
        return ['due_date' => 'date:Y-m-d', 'withdrawn_at' => 'datetime', 'version' => 'integer'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    protected static function newFactory(): HomeworkPostFactory
    {
        return HomeworkPostFactory::new();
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
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    /** @return HasMany<HomeworkAttachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(HomeworkAttachment::class)->whereNull('detached_at')->orderBy('id');
    }
}
