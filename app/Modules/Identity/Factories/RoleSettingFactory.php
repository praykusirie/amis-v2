<?php

namespace App\Modules\Identity\Factories;

use App\Modules\Identity\Models\RoleSetting;
use Illuminate\Database\Eloquent\Factories\Factory;
use Spatie\Permission\Models\Role;

/**
 * @extends Factory<RoleSetting>
 */
class RoleSettingFactory extends Factory
{
    protected $model = RoleSetting::class;

    public function definition(): array
    {
        $label = fake()->unique()->words(2, true);

        return [
            'role_id' => fn () => Role::create(['name' => str_replace(' ', '_', strtolower($label)).'_'.fake()->unique()->numberBetween(100, 99999)])->id,
            'label' => ucfirst($label),
            'label_key' => strtolower($label).'-'.fake()->unique()->numberBetween(100, 99999),
            'description' => null,
            'rank' => 10,
            'is_system' => false,
            'managers_may_assign' => false,
            'created_by_user_id' => null,
        ];
    }

    public function leader(): static
    {
        return $this->state(['rank' => 30]);
    }

    public function flagged(): static
    {
        return $this->state(['managers_may_assign' => true]);
    }
}
