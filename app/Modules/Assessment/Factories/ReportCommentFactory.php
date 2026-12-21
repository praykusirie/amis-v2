<?php

namespace App\Modules\Assessment\Factories;

use App\Modules\Assessment\Models\ReportComment;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReportComment>
 */
class ReportCommentFactory extends Factory
{
    protected $model = ReportComment::class;

    public function definition(): array
    {
        return [
            'student_id' => Student::factory(),
            'level_term_id' => LevelTerm::factory(),
            'class_teacher_notes' => '[FAKE] A steady term with good effort.',
            'version' => 1,
        ];
    }
}
