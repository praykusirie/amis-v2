<?php

namespace App\Modules\Assessment\Factories;

use App\Modules\Assessment\Models\ResultRelease;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Section;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ResultRelease>
 */
class ResultReleaseFactory extends Factory
{
    protected $model = ResultRelease::class;

    public function definition(): array
    {
        return [
            'level_term_id' => LevelTerm::factory(),
            'section_id' => Section::factory(),
            'status' => 'released',
            'released_at' => now(),
        ];
    }

    public function freezing(): static
    {
        return $this->state(['status' => 'freezing', 'released_at' => null]);
    }

    public function withdrawn(): static
    {
        return $this->state(['withdrawn_at' => now(), 'withdraw_reason' => 'Withdrawn for a check']);
    }
}
