<?php

namespace App\Modules\Attendance\Factories;

use App\Modules\Attendance\Models\SchoolClosure;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SchoolClosure>
 */
class SchoolClosureFactory extends Factory
{
    protected $model = SchoolClosure::class;

    public function definition(): array
    {
        $day = now()->addDays(fake()->numberBetween(1, 60))->toDateString();

        return ['start_date' => $day, 'end_date' => $day, 'reason' => 'Public holiday', 'created_by' => null];
    }
}
