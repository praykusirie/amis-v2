<?php

namespace App\Modules\Attendance\Models;

use App\Models\User;
use App\Modules\Attendance\Factories\ReportAttendanceFactory;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Term;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The term day totals that report cards print. This table is the ONLY thing a report card reads for attendance (docs/02-design.md).
 * A zero prints as 0 and a NULL as blank. Values change only on an explicit sync or a manual edit, never when read.
 *
 * @property int|null $days_of_school
 * @property int|null $days_absent
 * @property string $days_of_school_source
 * @property string $days_absent_source
 */
class ReportAttendance extends Model
{
    /** @use HasFactory<ReportAttendanceFactory> */
    use HasFactory;

    public const SOURCES = ['auto', 'manual', 'legacy'];

    /** The two number fields, each with its own `<field>_source`. */
    public const FIELDS = ['days_of_school', 'days_absent'];

    protected $table = 'report_attendance';

    protected $fillable = [
        'student_id',
        'term_id',
        'days_of_school',
        'days_absent',
        'days_of_school_source',
        'days_absent_source',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'days_of_school' => 'integer',
            'days_absent' => 'integer',
        ];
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
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    protected static function newFactory(): ReportAttendanceFactory
    {
        return ReportAttendanceFactory::new();
    }
}
