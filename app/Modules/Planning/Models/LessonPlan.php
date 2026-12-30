<?php

namespace App\Modules\Planning\Models;

use App\Models\User;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\Term;
use App\Modules\Planning\Factories\LessonPlanFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An optional lesson plan under one scheme row. Draft is private to its owner; submitted is read-only and visible to anyone who may view the pair.
 * Plans never count toward "missing" or coverage: those come from schemes only.
 *
 * @property int $id
 * @property int $academic_year_id
 * @property int $term_id
 * @property int $class_id
 * @property int $subject_id
 * @property int|null $scheme_row_id
 * @property int $week_no
 * @property int $day_no
 * @property int $lesson_no
 * @property string|null $topic
 * @property int|null $timing_minutes
 * @property string $status
 * @property Carbon|null $submitted_at
 * @property int $owner_id
 * @property int|null $updated_by
 * @property int $version
 */
class LessonPlan extends Model
{
    /** @use HasFactory<LessonPlanFactory> */
    use HasFactory;

    public const TEXT_FIELDS = ['activities_whole', 'activities_group', 'activities_individual', 'resources', 'evidence', 'differentiation', 'homework_extension'];

    protected $fillable = [
        'academic_year_id', 'term_id', 'class_id', 'subject_id', 'scheme_row_id', 'week_no', 'day_no', 'lesson_no', 'topic', 'timing_minutes',
        ...self::TEXT_FIELDS, 'status', 'submitted_at', 'owner_id', 'updated_by', 'version',
    ];

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime'];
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

    /** @return BelongsTo<SchemeRow, $this> */
    public function schemeRow(): BelongsTo
    {
        return $this->belongsTo(SchemeRow::class);
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return HasMany<LessonPlanObjective, $this> */
    public function objectives(): HasMany
    {
        return $this->hasMany(LessonPlanObjective::class)->orderBy('kind')->orderBy('sort');
    }

    /** @return BelongsToMany<FrameworkCode, $this> */
    public function frameworkCodes(): BelongsToMany
    {
        return $this->belongsToMany(FrameworkCode::class, 'lesson_plan_framework_codes');
    }

    protected static function newFactory(): LessonPlanFactory
    {
        return LessonPlanFactory::new();
    }
}
