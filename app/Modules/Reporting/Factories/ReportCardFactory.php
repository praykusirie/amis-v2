<?php

namespace App\Modules\Reporting\Factories;

use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Student;
use App\Modules\Reporting\Models\ReportCard;
use App\Modules\Reporting\Models\ReportTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ReportCard>
 */
class ReportCardFactory extends Factory
{
    protected $model = ReportCard::class;

    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'student_id' => Student::factory(),
            'level_term_id' => LevelTerm::factory(),
            'template_id' => ReportTemplate::factory(),
            'template_version' => 1,
            'version' => 1,
            'status' => 'draft',
            'provisional' => false,
            'render_state' => 'queued',
            'failure_code' => null,
            'payload' => [],
            'data_hash' => hash('sha256', fake()->uuid()),
            'printed_on' => now(),
            'pdf_path' => null,
            'generated_by' => null,
        ];
    }

    public function draft(): static
    {
        return $this->state(['status' => 'draft', 'render_state' => 'ready']);
    }

    public function approved(): static
    {
        return $this->state(['status' => 'approved', 'render_state' => 'ready', 'approved_at' => now()]);
    }

    public function published(): static
    {
        return $this->state(['status' => 'published', 'render_state' => 'ready', 'approved_at' => now(), 'published_at' => now()]);
    }

    public function stale(): static
    {
        return $this->state(['stale_at' => now()]);
    }

    public function provisional(): static
    {
        return $this->state(['provisional' => true]);
    }
}
