<?php

namespace App\Modules\Assessment\Factories;

use App\Modules\Assessment\Models\SchemeSubjectYearGroup;
use App\Modules\Assessment\Models\SchemeVersion;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\YearGroup;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SchemeSubjectYearGroup>
 */
class SchemeSubjectYearGroupFactory extends Factory
{
    protected $model = SchemeSubjectYearGroup::class;

    public function definition(): array
    {
        return [
            'scheme_version_id' => SchemeVersion::factory(),
            'subject_id' => Subject::factory(),
            'year_group_id' => YearGroup::factory(),
        ];
    }
}
