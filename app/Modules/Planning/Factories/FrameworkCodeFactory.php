<?php

namespace App\Modules\Planning\Factories;

use App\Modules\Planning\Models\FrameworkCode;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<FrameworkCode> */
class FrameworkCodeFactory extends Factory
{
    protected $model = FrameworkCode::class;

    public function definition(): array
    {
        return ['code' => 'FC'.fake()->unique()->numberBetween(1, 99999), 'title' => fake()->words(2, true), 'is_active' => true];
    }
}
