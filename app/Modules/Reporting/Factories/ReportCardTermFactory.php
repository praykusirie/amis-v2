<?php

namespace App\Modules\Reporting\Factories;

use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Section;
use App\Modules\Reporting\Models\ReportCardTerm;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ReportCardTerm> */
class ReportCardTermFactory extends Factory
{
    protected $model = ReportCardTerm::class;

    public function definition(): array
    {
        return ['level_term_id' => LevelTerm::factory(), 'section_id' => Section::factory(), 'mode' => 'open', 'opened_by' => null, 'reason' => null];
    }

    public function closed(): static
    {
        return $this->state(['mode' => 'closed']);
    }
}
