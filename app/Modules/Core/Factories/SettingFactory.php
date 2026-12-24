<?php

namespace App\Modules\Core\Factories;

use App\Modules\Core\Models\Setting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Setting>
 */
class SettingFactory extends Factory
{
    protected $model = Setting::class;

    public function definition(): array
    {
        return ['key' => 'test.'.fake()->unique()->lexify('??????'), 'value' => fake()->word(), 'updated_by' => null];
    }
}
