<?php

namespace App\Modules\Assessment\Factories;

use App\Modules\Assessment\Models\ResultSnapshot;
use App\Modules\Assessment\Models\SchemeVersion;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Subject;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ResultSnapshot>
 */
class ResultSnapshotFactory extends Factory
{
    protected $model = ResultSnapshot::class;

    public function definition(): array
    {
        return [
            'student_id' => Student::factory(),
            'subject_id' => Subject::factory(),
            'level_term_id' => LevelTerm::factory(),
            'snapshot_version' => 1,
            'scheme_version_id' => SchemeVersion::factory(),
            'result_type' => 'weighted_components',
            'payload' => ['final' => null],
        ];
    }
}
