<?php

namespace App\Modules\Assessment\Factories;

use App\Modules\Assessment\Models\SubjectComment;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Subject;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SubjectComment>
 */
class SubjectCommentFactory extends Factory
{
    protected $model = SubjectComment::class;

    public function definition(): array
    {
        return [
            'student_id' => Student::factory(),
            'subject_id' => Subject::factory(),
            'level_term_id' => LevelTerm::factory(),
            'strengths' => '[FAKE] Works carefully.',
            'version' => 1,
        ];
    }
}
