<?php

namespace App\Modules\Core\Factories;

use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Subject;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Subject>
 */
class SubjectFactory extends Factory
{
    protected $model = Subject::class;

    public function definition(): array
    {
        return [
            'section_id' => Section::factory(),
            'name' => fake()->unique()->words(2, true),
            'code' => strtoupper(fake()->lexify('???')),
            'subject_type' => 'Academic',
            'category' => null,
            'is_optional' => false,
            'is_active' => true,
        ];
    }

    public function optional(): static
    {
        return $this->state(['is_optional' => true]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
