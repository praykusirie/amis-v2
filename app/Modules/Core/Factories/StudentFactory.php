<?php

namespace App\Modules\Core\Factories;

use App\Modules\Core\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Student>
 */
class StudentFactory extends Factory
{
    protected $model = Student::class;

    public function definition(): array
    {
        return [
            'admission_number' => strtoupper(fake()->unique()->bothify('AMI-####')),
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'preferred_name' => null,
            'date_of_birth' => fake()->dateTimeBetween('-18 years', '-3 years')->format('Y-m-d'),
            'gender' => fake()->randomElement(['M', 'F']),
            'nationality' => fake()->randomElement(['Tanzanian', 'Kenyan', 'British', 'American']),
            'house' => null,
            'photo_path' => null,
            'status' => 'active',
            'left_at' => null,
            'left_reason' => null,
        ];
    }

    public function left(): static
    {
        return $this->state([
            'status' => 'left',
            'left_at' => now(),
            'left_reason' => 'Family relocated.',
        ]);
    }
}
