<?php

namespace App\Modules\Homework\Factories;

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\Term;
use App\Modules\Homework\Models\HomeworkPost;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<HomeworkPost> */
class HomeworkPostFactory extends Factory
{
    protected $model = HomeworkPost::class;

    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'academic_year_id' => AcademicYear::factory(),
            'term_id' => Term::factory(),
            'class_id' => SchoolClass::factory(),
            'subject_id' => Subject::factory(),
            'posted_by' => User::factory(),
            'kind' => 'homework',
            'title' => fake()->sentence(3),
            'instructions' => fake()->sentence(),
            'due_date' => now()->addDays(3)->toDateString(),
            'status' => 'active',
            'version' => 1,
        ];
    }
}
