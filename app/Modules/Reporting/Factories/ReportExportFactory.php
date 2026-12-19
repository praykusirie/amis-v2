<?php

namespace App\Modules\Reporting\Factories;

use App\Models\User;
use App\Modules\Reporting\Models\ReportExport;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<ReportExport> */
class ReportExportFactory extends Factory
{
    protected $model = ReportExport::class;

    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'user_id' => User::factory(),
            'report_key' => 'student-list',
            'format' => 'csv',
            'status' => 'queued',
            'spec' => ['filters' => [], 'columns' => [], 'sort' => null, 'dir' => 'asc'],
            'expires_at' => now()->addDays(7),
        ];
    }
}
