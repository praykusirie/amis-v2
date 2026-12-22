<?php

namespace App\Modules\Attendance\Models;

use App\Models\User;
use App\Modules\Attendance\Factories\DailyAttendanceTrashFactory;
use App\Modules\Core\Models\SchoolClass;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property Carbon $attendance_date
 * @property Carbon $cleared_at
 * @property Carbon $purge_after
 * @property Carbon|null $restored_at
 * @property array<int, array{student_id: int, status: string, note: string|null, recorded_by: int|null, version: int}> $payload
 */
class DailyAttendanceTrash extends Model
{
    /** @use HasFactory<DailyAttendanceTrashFactory> */
    use HasFactory;

    /** How long a cleared register can be brought back. */
    public const KEEP_DAYS = 90;

    protected $table = 'daily_attendance_trash';

    protected $fillable = [
        'class_id',
        'attendance_date',
        'term_id',
        'cleared_by',
        'cleared_at',
        'purge_after',
        'restored_at',
        'restored_by',
        'payload',
    ];

    protected function casts(): array
    {
        return [
            'attendance_date' => 'date:Y-m-d',
            'cleared_at' => 'datetime',
            'purge_after' => 'datetime',
            'restored_at' => 'datetime',
            'payload' => 'array',
        ];
    }

    /** @return BelongsTo<SchoolClass, $this> */
    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    /** @return BelongsTo<User, $this> */
    public function clearedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cleared_by');
    }

    protected static function newFactory(): DailyAttendanceTrashFactory
    {
        return DailyAttendanceTrashFactory::new();
    }
}
