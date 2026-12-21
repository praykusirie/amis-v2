<?php

namespace Tests\Feature\Reporting;

use App\Models\User;
use App\Modules\Core\Models\StudentSubject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ReportsWorld;
use Tests\TestCase;

class SubjectFilterTest extends TestCase
{
    use RefreshDatabase;
    use ReportsWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
    }

    /** @return array<string, list<string>> subject name => class ids it applies to, as the page receives them */
    private function offered(User $user, string $report = 'term-results'): array
    {
        $filters = $this->props($this->actingAs($user)->get($this->reportUrl('results', $report)))['filters'];
        $subject = collect($filters)->firstWhere('key', 'subject_id');

        return collect($subject['options'])->mapWithKeys(fn ($o) => [explode(' (', $o['label'])[0] => $o['classes']])->all();
    }

    public function test_a_class_is_offered_only_the_subjects_of_its_own_section(): void
    {
        $year9 = $this->classOf('Year 9');
        $section = $year9->yearGroup->section->code;
        $this->makeSubject('Algebra', $section);
        $this->makeSubject('Accounting', 'a_level');
        $this->makeSubject('Art', 'primary');
        $this->makeSubject('Biology', 'igcse');
        $admin = $this->makeUser('admin');

        $offered = $this->offered($admin);

        $this->assertContains((string) $year9->id, $offered['Algebra']);
        foreach (['Accounting', 'Art', 'Biology'] as $other) {
            $this->assertNotContains((string) $year9->id, $offered[$other] ?? [], "$other must not be offered for Year 9");
        }
    }

    public function test_an_optional_subject_is_offered_only_where_pupils_of_the_class_take_it(): void
    {
        $year9a = $this->classOf('Year 9');
        $year9b = $this->classOf('Year 9', 'B');
        $french = $this->makeSubject('French', $year9a->yearGroup->section->code, true);
        $student = $this->enrolStudent($year9a);
        StudentSubject::create(['student_id' => $student->id, 'subject_id' => $french->id, 'class_id' => $year9a->id, 'academic_year_id' => $this->year->id]);

        $classes = $this->offered($this->makeUser('admin'))['French'];

        $this->assertSame([(string) $year9a->id], $classes);
        $this->assertNotContains((string) $year9b->id, $classes);
    }

    public function test_a_subject_teacher_is_offered_only_their_assigned_subject_for_each_class(): void
    {
        $a = $this->classOf('Year 10');
        $b = $this->classOf('Year 10', 'B');
        $physics = $this->makeSubject('Physics');
        $chemistry = $this->makeSubject('Chemistry');
        $teacher = $this->makeUser('subject_teacher', 'igcse');
        $this->assignTeacher($teacher, $a, $physics);
        $this->assignTeacher($teacher, $b, $chemistry);

        $offered = $this->offered($teacher);

        $this->assertSame([(string) $a->id], $offered['Physics']);
        $this->assertSame([(string) $b->id], $offered['Chemistry']);
    }

    public function test_a_stale_subject_is_dropped_on_view_and_refused_on_export(): void
    {
        $year9 = $this->classOf('Year 9');
        $stale = $this->makeSubject('Accounting', 'a_level');
        $admin = $this->makeUser('admin');
        $query = $this->resultFilters($year9->id) + ['subject_id' => $stale->id];

        $page = $this->props($this->actingAs($admin)->get($this->reportUrl('results', 'marks-sheet', $query)));
        $this->assertArrayNotHasKey('subject_id', (array) $page['values']);
        $this->assertSame(['Subject'], $page['missing']);

        $this->actingAs($admin)->postJson('/reports/results/marks-sheet/exports', ['format' => 'csv'] + $query)->assertStatus(422);
    }
}
