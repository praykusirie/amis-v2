<?php

namespace App\Modules\Attendance\Factories;

use App\Modules\Attendance\Models\DailyAttendanceTrash;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Term;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DailyAttendanceTrash>
 */
class DailyAttendanceTrashFactory extends Factory
{
    protected $model = DailyAttendanceTrash::class;

    public function definition(): array
    {
        return [
            'class_id' => SchoolClass::factory(),
            'attendance_date' => now()->toDateString(),
            'term_id' => Term::factory(),
            'cleared_by' => null,
            'cleared_at' => now(),
            'purge_after' => now()->addDays(DailyAttendanceTrash::KEEP_DAYS),
            'payload' => [],
        ];
    }
}
