<?php

namespace App\Modules\Core\Factories;

use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Term;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LevelTerm>
 */
class LevelTermFactory extends Factory
{
    protected $model = LevelTerm::class;

    public function definition(): array
    {
        return [
            'term_id' => Term::factory(),
            'level' => fake()->randomElement(['primary', 'secondary']),
            'status' => 'open',
            'is_locked' => false,
            'results_released' => false,
            'allow_edit' => false,
            'unlock_until' => null,
            'updated_by' => null,
        ];
    }

    public function forLevel(string $level): static
    {
        return $this->state(['level' => $level]);
    }

    public function closed(): static
    {
        return $this->state(['status' => 'closed', 'is_locked' => true]);
    }
}
