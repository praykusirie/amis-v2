<?php

namespace App\Modules\Assessment\Factories;

use App\Modules\Assessment\Models\CommentRule;
use App\Modules\Assessment\Models\GradeScale;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CommentRule>
 */
class CommentRuleFactory extends Factory
{
    protected $model = CommentRule::class;

    public function definition(): array
    {
        return [
            'grade_scale_id' => GradeScale::factory(),
            'grade_label' => 'A',
            'template_text' => '[FAKE] {name} achieved {grade} in {subject}.',
            'is_active' => true,
        ];
    }
}
