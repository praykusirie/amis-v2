<?php

namespace App\Modules\Core\Models;

use App\Models\User;
use App\Modules\Core\Factories\StudentFactory;
use App\Modules\Identity\Models\Guardian;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Student extends Model
{
    /** @use HasFactory<StudentFactory> */
    use HasFactory;

    protected $fillable = [
        'admission_number',
        'first_name',
        'last_name',
        'preferred_name',
        'date_of_birth',
        'gender',
        'nationality',
        'house',
        'photo_path',
        'status',
        'left_at',
        'left_reason',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'left_at' => 'datetime',
        ];
    }

    public function getFullNameAttribute(): string
    {
        return $this->first_name.' '.$this->last_name;
    }

    /** @return HasMany<Enrollment, $this> */
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    /** @return HasOne<Enrollment, $this> */
    public function activeEnrollment(): HasOne
    {
        return $this->hasOne(Enrollment::class)->where('status', 'active');
    }

    /** @return HasMany<StudentLeaveRequest, $this> */
    public function leaveRequests(): HasMany
    {
        return $this->hasMany(StudentLeaveRequest::class);
    }

    /** @return BelongsToMany<Guardian, $this> */
    public function guardians(): BelongsToMany
    {
        return $this->belongsToMany(Guardian::class, 'guardian_student')
            ->withPivot(['relation', 'is_primary', 'receive_reports']);
    }

    /**
     * Students who share at least one guardian with this student.
     *
     * @return Builder<Student>
     */
    public function siblings(): Builder
    {
        // Use the loaded relation when available to avoid an extra query
        $guardianIds = $this->relationLoaded('guardians')
            ? $this->guardians->pluck('id')
            : $this->guardians()->pluck('guardians.id');

        return Student::whereHas('guardians', fn (Builder $q) => $q->whereIn('guardians.id', $guardianIds))
            ->where('id', '!=', $this->id);
    }

    /**
     * Scope to students visible to the given user.
     * - super_admin / admin: all students
     * - Heads / deputies: students in their sections
     * - homeroom / assistant: students in their assigned class(es) only
     * - subject_teacher: students in classes where they have a teacher_assignment for the current year
     * - Others with students.view: students in their sections
     *
     * @param  Builder<Student>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        // School-wide roles see every student; section/class scoping does not apply.
        if ($user->hasRole(['super_admin', 'admin', 'admission_officer', 'accountant'])) {
            return;
        }

        $staffClassIds = ClassStaff::where('user_id', $user->id)->pluck('class_id');

        // Subject teachers see students in classes where they have a teacher_assignment for the current year.
        $currentYear = AcademicYear::where('is_current', true)->first();
        $teacherClassIds = $currentYear
            ? TeacherAssignment::where('user_id', $user->id)
                ->where('academic_year_id', $currentYear->id)
                ->pluck('class_id')
            : collect();

        $classIds = $staffClassIds->merge($teacherClassIds)->unique();

        if ($user->hasRole(['homeroom_teacher', 'assistant_teacher', 'subject_teacher']) || $classIds->isNotEmpty()) {
            $query->whereHas('activeEnrollment', fn (Builder $q) => $q->whereIn('class_id', $classIds));

            return;
        }

        // Section-scoped roles
        $sectionIds = $user->scopedSections()->pluck('sections.id');
        $yearGroupIds = YearGroup::whereIn('section_id', $sectionIds)->pluck('id');
        $classIds = SchoolClass::whereIn('year_group_id', $yearGroupIds)->pluck('id');

        $query->whereHas('activeEnrollment', fn (Builder $q) => $q->whereIn('class_id', $classIds));
    }

    protected static function newFactory(): StudentFactory
    {
        return StudentFactory::new();
    }
}
