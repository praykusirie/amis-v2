<?php

namespace App\Modules\Attendance\Models;

use App\Models\User;
use App\Modules\Attendance\Factories\DailyAttendanceFactory;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Term;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One student on one school day. version rises on every change so two people on one class cannot overwrite each other silently.
 *
 * @property string $status
 * @property int $version
 */
class DailyAttendance extends Model
{
    /** @use HasFactory<DailyAttendanceFactory> */
    use HasFactory;

    public const STATUSES = ['present', 'absent', 'late', 'excused'];

    protected $table = 'daily_attendance';

    protected $fillable = [
        'class_id',
        'student_id',
        'term_id',
        'attendance_date',
        'status',
        'note',
        'recorded_by',
        'version',
    ];

    protected function casts(): array
    {
        return [
            'attendance_date' => 'date:Y-m-d',
            'version' => 'integer',
        ];
    }

    /** @return BelongsTo<SchoolClass, $this> */
    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<Term, $this> */
    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    protected static function newFactory(): DailyAttendanceFactory
    {
        return DailyAttendanceFactory::new();
    }
}
