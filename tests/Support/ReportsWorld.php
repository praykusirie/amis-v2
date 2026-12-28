<?php

namespace Tests\Support;

use App\Modules\Assessment\Models\NumericScore;
use App\Modules\Assessment\Models\ResultRelease;
use App\Modules\Assessment\Models\ResultSnapshot;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Subject;
use App\Modules\Reporting\Models\ReportCardTerm;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OpenSpout\Reader\CSV\Reader;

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
        foreach (Section::all() as $section) {
            ResultRelease::factory()->create(['level_term_id' => $term->id, 'section_id' => $section->id]);
        }

        return $term;
    }

    /** Opens cards for every section of one level term (default: all level terms of the test school). Without an open row no card can be made (4c-R20). */
    protected function openCards(?LevelTerm $term = null): void
    {
        foreach ($term === null ? LevelTerm::all() : [$term] as $levelTerm) {
            foreach (Section::all() as $section) {
                ReportCardTerm::updateOrCreate(['level_term_id' => $levelTerm->id, 'section_id' => $section->id], ['mode' => 'open']);
            }
        }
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

    /** Bulk-inserts students with enrolments in the current year, in chunks (the factories are too slow for thousands). */
    protected function bulkEnrol(SchoolClass $class, int $count, string $prefix = 'BULK'): void
    {
        $now = now()->toDateTimeString();
        for ($from = 0; $from < $count; $from += 500) {
            $n = min(500, $count - $from);
            $students = [];
            for ($i = 0; $i < $n; $i++) {
                $k = $from + $i;
                $students[] = ['admission_number' => sprintf('%s-%05d', $prefix, $k), 'date_of_birth' => '2012-01-01', 'nationality' => 'Tanzanian', 'first_name' => "First{$k}", 'last_name' => "Last{$k}", 'gender' => $k % 2 ? 'M' : 'F', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now];
            }
            DB::table('students')->insert($students);
            $ids = DB::table('students')->where('admission_number', 'like', $prefix.'-%')->whereIn('admission_number', array_column($students, 'admission_number'))->pluck('id');
            DB::table('student_enrollments')->insert($ids->map(fn ($id) => [
                'student_id' => $id, 'academic_year_id' => $this->year->id, 'class_id' => $class->id, 'status' => 'active',
                'starts_on' => now()->startOfYear()->format('Y-m-d'), 'created_at' => $now, 'updated_at' => $now,
            ])->all());
        }
    }

    /** @return list<list<mixed>> every row of a CSV or XLSX file's first sheet */
    protected function readRows(string $path, string $format): array
    {
        $reader = $format === 'csv' ? new Reader : new \OpenSpout\Reader\XLSX\Reader;
        $reader->open($path);
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
            break;
        }
        $reader->close();

        return $rows;
    }
}
