<?php

namespace Tests\Support;

use App\Modules\Assessment\Models\NumericScore;
use App\Modules\Assessment\Models\ResultSnapshot;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Subject;
use Illuminate\Testing\TestResponse;

/** MarksWorld plus small builders for the Reports tests. */
trait ReportsWorld
{
    use MarksWorld;

    /** One mark on the marks sheet, written straight to the table (the entry screens have their own tests). */
    protected function score(Student $student, Subject $subject, string $key, int $value, ?LevelTerm $term = null, string $scheme = 'IGCSE', string $status = 'entered'): NumericScore
    {
        return NumericScore::updateOrCreate(
            ['student_id' => $student->id, 'subject_id' => $subject->id, 'level_term_id' => ($term ?? $this->term)->id, 'scheme_component_id' => $this->componentId($key, $scheme)],
            ['value' => $status === 'entered' ? $value : null, 'status' => $status, 'version' => 1],
        );
    }

    /** All five secondary components at one value, so the final equals it. */
    protected function allMarks(Student $student, Subject $subject, int $value, ?LevelTerm $term = null): void
    {
        foreach (['cl1', 'cl2', 'cl3', 'midterm', 'endterm'] as $key) {
            $this->score($student, $subject, $key, $value, $term);
        }
    }

    /** @param  array<string, mixed>  $payload */
    protected function freeze(Student $student, Subject $subject, array $payload, ?LevelTerm $term = null, int $version = 1): ResultSnapshot
    {
        return ResultSnapshot::create([
            'student_id' => $student->id, 'subject_id' => $subject->id, 'level_term_id' => ($term ?? $this->term)->id, 'snapshot_version' => $version,
            'scheme_version_id' => $this->schemeNamed('IGCSE')->versions()->orderByDesc('version')->firstOrFail()->id,
            'result_type' => 'weighted_components', 'payload' => $payload,
        ]);
    }

    protected function release(?LevelTerm $term = null): LevelTerm
    {
        $term ??= $this->term;
        $term->update(['status' => 'closed', 'results_released' => true]);

        return $term;
    }

    /** @return array<string, mixed> */
    protected function props(TestResponse $response): array
    {
        return $response->viewData('page')['props'];
    }

    /** @param  array<string, mixed>  $query */
    protected function reportUrl(string $group, string $report, array $query = []): string
    {
        return "/reports/{$group}/{$report}".($query === [] ? '' : '?'.http_build_query($query));
    }

    /** @return array<string, mixed> the filters the results reports need for the open secondary term */
    protected function resultFilters(int $classId, ?LevelTerm $term = null, array $more = []): array
    {
        $term ??= $this->term;

        return ['year' => $term->term->academic_year_id, 'term_id' => $term->term_id, 'class_id' => $classId] + $more;
    }
}
