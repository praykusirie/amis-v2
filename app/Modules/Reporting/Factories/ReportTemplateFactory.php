<?php

namespace App\Modules\Reporting\Factories;

use App\Modules\Reporting\Models\ReportTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReportTemplate>
 */
class ReportTemplateFactory extends Factory
{
    protected $model = ReportTemplate::class;

    public function definition(): array
    {
        return [
            'key' => 'secondary',
            'name' => 'Secondary',
            'view' => 'reports.cards.secondary',
            'config' => ['prints_attendance' => true, 'prints_overall_average' => false],
            'version' => 1,
            'is_active' => true,
        ];
    }
}
