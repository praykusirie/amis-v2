<?php

namespace App\Modules\Core\Factories;

use App\Modules\Core\Models\AcademicYear;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AcademicYear>
 */
class AcademicYearFactory extends Factory
{
    protected $model = AcademicYear::class;

    public function definition(): array
    {
        $startYear = fake()->unique()->numberBetween(1950, 2100);

        return [
            'year_label' => $startYear.'-'.($startYear + 1),
            'start_date' => $startYear.'-08-01',
            'end_date' => ($startYear + 1).'-07-31',
            'is_current' => false,
        ];
    }

    public function current(): static
    {
        return $this->state(['is_current' => true]);
    }
}
