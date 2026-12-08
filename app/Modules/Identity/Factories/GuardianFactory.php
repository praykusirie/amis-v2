<?php

namespace App\Modules\Identity\Factories;

use App\Modules\Identity\Models\Guardian;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Guardian>
 */
class GuardianFactory extends Factory
{
    protected $model = Guardian::class;

    public function definition(): array
    {
        $localPhone = '0'.fake()->numerify('7########');
        $e164 = '+255'.substr($localPhone, 1);

        return [
            'full_name' => fake()->name(),
            'phone' => $localPhone,
            'phone_e164' => $e164,
            'whatsapp' => null,
            'email' => strtolower(fake()->safeEmail()),
            'preferred_channel' => fake()->randomElement(['sms', 'whatsapp', 'email']),
            'receive_reports' => true,
            'is_primary' => false,
            'address' => null,
            'occupation' => null,
            'notes' => null,
            'user_id' => null,
            'created_by' => null,
        ];
    }
}
