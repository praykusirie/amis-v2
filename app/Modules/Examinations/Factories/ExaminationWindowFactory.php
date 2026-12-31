<?php

namespace App\Modules\Examinations\Factories;

use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Term;
use App\Modules\Examinations\Models\ExaminationWindow;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ExaminationWindow> */
class ExaminationWindowFactory extends Factory
{
    protected $model = ExaminationWindow::class;

    public function definition(): array
    {
        return [
            'academic_year_id' => AcademicYear::factory(),
            'term_id' => Term::factory(),
            'section_id' => Section::factory(),
            'title' => fake()->words(3, true),
            'opens_at' => now()->subDay(),
            'closes_at' => now()->addWeek(),
            'status' => 'open',
        ];
    }
}
