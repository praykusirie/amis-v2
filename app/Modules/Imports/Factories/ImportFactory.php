<?php

namespace App\Modules\Imports\Factories;

use App\Models\User;
use App\Modules\Imports\Models\Import;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Import>
 */
class ImportFactory extends Factory
{
    protected $model = Import::class;

    public function definition(): array
    {
        return [
            'type' => 'students',
            'user_id' => User::factory(),
            'original_filename' => 'students.csv',
            'stored_path' => 'imports/students.csv',
            'status' => 'uploaded',
            'options' => null,
            'totals' => null,
        ];
    }

    public function completed(): static
    {
        return $this->state([
            'status' => 'completed',
            'completed_at' => now(),
        ]);
    }

    public function cancelled(): static
    {
        return $this->state([
            'status' => 'cancelled',
            'cancelled_at' => now(),
        ]);
    }
}
