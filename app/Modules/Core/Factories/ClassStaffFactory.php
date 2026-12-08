<?php

namespace App\Modules\Core\Factories;

use App\Models\User;
use App\Modules\Core\Models\ClassStaff;
use App\Modules\Core\Models\SchoolClass;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClassStaff>
 */
class ClassStaffFactory extends Factory
{
    protected $model = ClassStaff::class;

    public function definition(): array
    {
        return [
            'class_id' => SchoolClass::factory(),
            'user_id' => User::factory(),
            'role' => fake()->randomElement(['homeroom', 'assistant']),
        ];
    }

    public function homeroom(): static
    {
        return $this->state(['role' => 'homeroom']);
    }

    public function assistant(): static
    {
        return $this->state(['role' => 'assistant']);
    }
}
