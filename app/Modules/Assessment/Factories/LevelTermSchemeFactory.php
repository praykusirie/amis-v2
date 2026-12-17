<?php

namespace App\Modules\Assessment\Factories;

use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Assessment\Models\SchemeVersion;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\YearGroup;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LevelTermScheme>
 */
class LevelTermSchemeFactory extends Factory
{
    protected $model = LevelTermScheme::class;

    public function definition(): array
    {
        return [
            'level_term_id' => LevelTerm::factory(),
            'year_group_id' => YearGroup::factory(),
            'entry_kind' => 'numeric',
            'scheme_version_id' => SchemeVersion::factory(),
        ];
    }
}
