<?php

namespace App\Modules\Reporting\Factories;

use App\Models\User;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Reporting\Models\ReportCardBatch;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<ReportCardBatch> */
class ReportCardBatchFactory extends Factory
{
    protected $model = ReportCardBatch::class;

    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(), 'class_id' => SchoolClass::factory(), 'section_id' => Section::factory(), 'level_term_id' => LevelTerm::factory(),
            'scope' => 'class', 'requested_by' => User::factory(), 'status' => 'queued', 'total' => 0, 'done' => 0, 'failed' => 0, 'cursor' => 0,
        ];
    }
}
