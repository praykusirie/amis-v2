<?php

namespace App\Modules\Core\Models;

use App\Models\User;
use App\Modules\Core\Factories\StudentLeaveRequestFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentLeaveRequest extends Model
{
    /** @use HasFactory<StudentLeaveRequestFactory> */
    use HasFactory;

    protected $fillable = [
        'student_id',
        'class_id',
        'requested_by',
        'leave_date',
        'reason',
        'status',
        'reviewed_by',
        'review_note',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'leave_date' => 'date',
            'reviewed_at' => 'datetime',
        ];
    }

    /**
     * Requests the viewer may see. Pending ones follow the student's current visibility (they are still
     * enrolled); decided ones follow the section of the request's own class, because an approved
     * request closes the enrolment and the student would otherwise vanish from the viewer's history.
     *
     * @param  Builder<StudentLeaveRequest>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->hasRole(['super_admin', 'admin'])) {
            return;
        }

        // Never reviewers (see the policy), so they get no list either.
        if ($user->hasRole(['admission_officer', 'accountant'])) {
            $query->whereIn('id', []);

            return;
        }

        $sectionIds = $user->scopedSections()->pluck('sections.id');

        $query->where(fn (Builder $q) => $q
            ->where(fn (Builder $p) => $p->where('status', 'pending')
                ->whereHas('student', fn (Builder $s) => $s->visibleTo($user)))
            ->orWhere(fn (Builder $d) => $d->where('status', '!=', 'pending')
                ->whereHas('schoolClass.yearGroup', fn (Builder $y) => $y->whereIn('section_id', $sectionIds))));
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<SchoolClass, $this> */
    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    protected static function newFactory(): StudentLeaveRequestFactory
    {
        return StudentLeaveRequestFactory::new();
    }
}
