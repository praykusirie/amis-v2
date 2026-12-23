<?php

namespace App\Modules\Assessment\Factories;

use App\Models\User;
use App\Modules\Assessment\Models\ResultCorrection;
use App\Modules\Assessment\Models\ResultSnapshot;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ResultCorrection>
 */
class ResultCorrectionFactory extends Factory
{
    protected $model = ResultCorrection::class;

    public function definition(): array
    {
        return [
            'result_snapshot_id' => ResultSnapshot::factory(['snapshot_version' => 2]),
            'reason' => 'Marks were entered against the wrong pupil.',
            'changes' => [],
            'corrected_by' => User::factory(),
        ];
    }
}
