<?php

namespace App\Modules\Examinations\Factories;

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\Term;
use App\Modules\Examinations\Models\ExaminationSubmission;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<ExaminationSubmission> */
class ExaminationSubmissionFactory extends Factory
{
    protected $model = ExaminationSubmission::class;

    public function definition(): array
    {
        $uuid = (string) Str::uuid();

        return [
            'uuid' => $uuid,
            'academic_year_id' => AcademicYear::factory(),
            'term_id' => Term::factory(),
            'class_id' => SchoolClass::factory(),
            'subject_id' => Subject::factory(),
            'document_type' => 'exam',
            'title' => fake()->words(3, true),
            'file_path' => "exams/1/{$uuid}/".Str::uuid().'.pdf',
            'original_filename' => 'paper.pdf',
            'file_mime' => 'application/pdf',
            'file_size' => 100,
            'copies_required' => 10,
            'needed_by' => now()->addWeek()->toDateString(),
            'status' => 'submitted',
            'submitted_by' => User::factory(),
        ];
    }
}
