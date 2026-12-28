<?php

namespace App\Modules\Reporting\Factories;

use App\Modules\Core\Models\Student;
use App\Modules\Reporting\Models\ReportCardBatch;
use App\Modules\Reporting\Models\ReportCardBatchItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ReportCardBatchItem> */
class ReportCardBatchItemFactory extends Factory
{
    protected $model = ReportCardBatchItem::class;

    public function definition(): array
    {
        return ['batch_id' => ReportCardBatch::factory(), 'student_id' => Student::factory(), 'report_card_id' => null, 'state' => 'pending', 'failure_code' => null, 'unchanged' => false];
    }
}
