<?php

namespace App\Modules\Assessment\Factories;

use App\Modules\Assessment\Models\SchemeReportSubject;
use App\Modules\Assessment\Models\SchemeVersion;
use App\Modules\Core\Models\Subject;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SchemeReportSubject>
 */
class SchemeReportSubjectFactory extends Factory
{
    protected $model = SchemeReportSubject::class;

    public function definition(): array
    {
        return [
            'scheme_version_id' => SchemeVersion::factory(),
            'subject_id' => Subject::factory(),
            'sort' => 1,
        ];
    }
}
