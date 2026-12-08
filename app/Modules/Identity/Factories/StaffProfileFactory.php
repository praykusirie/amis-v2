<?php

namespace App\Modules\Identity\Factories;

use App\Models\User;
use App\Modules\Identity\Models\StaffProfile;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StaffProfile>
 */
class StaffProfileFactory extends Factory
{
    protected $model = StaffProfile::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'staff_number' => fake()->optional()->numerify('ST###'),
            'phone' => fake()->optional()->phoneNumber(),
            'job_title' => fake()->optional()->jobTitle(),
            'department' => fake()->optional()->randomElement(['Academic', 'Administration', 'Support']),
            'employment_type' => fake()->randomElement(['full_time', 'part_time', 'contract']),
            'date_joined' => fake()->optional()->date(),
            'emergency_contact_name' => fake()->optional()->name(),
            'emergency_contact_phone' => fake()->optional()->phoneNumber(),
            'photo_path' => null,
        ];
    }
}
