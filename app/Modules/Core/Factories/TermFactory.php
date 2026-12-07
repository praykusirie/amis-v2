<?php

namespace App\Modules\Core\Factories;

use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\Term;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Term>
 */
class TermFactory extends Factory
{
    protected $model = Term::class;

    public function definition(): array
    {
        return [
            'academic_year_id' => AcademicYear::factory(),
            'name' => fake()->randomElement(['Term 1', 'Term 2', 'Term 3']),
            'sort_order' => fake()->numberBetween(1, 3),
            'start_date' => fake()->date(),
            'end_date' => fake()->date(),
        ];
    }
}
