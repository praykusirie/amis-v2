<?php

namespace App\Modules\Core\Factories;

use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\YearGroup;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SchoolClass>
 */
class SchoolClassFactory extends Factory
{
    protected $model = SchoolClass::class;

    public function definition(): array
    {
        return [
            'year_group_id' => YearGroup::factory(),
            'stream' => fake()->randomElement(['A', 'B', null]),
            'is_active' => true,
        ];
    }

    public function noStream(): static
    {
        return $this->state(['stream' => null]);
    }
}
