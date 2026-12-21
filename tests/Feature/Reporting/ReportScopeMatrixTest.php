<?php

namespace Tests\Feature\Reporting;

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Reporting\Support\ReportContext;
use App\Modules\Reporting\Support\ReportRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\ReportsWorld;
use Tests\TestCase;

/** Role x class access for the results reports, proved through the URL (the dropdown is not the control). */
/** The same refusal without the sign-out middleware in front: the policy and the context both say no to a deactivated account. */
final class ReportScopeProbe
{
    public static function refusal(User $user): int
    {
        $registry = app(ReportRegistry::class);
        $allowed = Gate::forUser($user)->allows('view', $registry->find('results', 'term-results'));
        try {
            new ReportContext($user);
        } catch (HttpException $e) {
            return $allowed ? 200 : $e->getStatusCode();
        }

        return 200;
    }
}

class ReportScopeMatrixTest extends TestCase
{
    use RefreshDatabase;
    use ReportsWorld;

    /** @var array<string, SchoolClass> */
    private array $c = [];

    private Subject $physics;

    private Subject $chemistry;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        $this->c = ['y10a' => $this->classOf('Year 10'), 'y10b' => $this->classOf('Year 10', 'B'), 'y8' => $this->classOf('Year 8'), 'y3' => $this->classOf('Year 3')];
        $this->physics = $this->makeSubject('Physics');
        $this->chemistry = $this->makeSubject('Chemistry');
        $this->enrolStudent($this->c['y10a']);
    }

    private function statusFor(User $user, string $class, string $report = 'term-results'): int
    {
        $more = $report === 'term-results' ? [] : ['subject_id' => $this->physics->id];

        return $this->actingAs($user)->get($this->reportUrl('results', $report, $this->resultFilters($this->c[$class]->id, null, $more)))->status();
    }

    /** @param  array<string, int>  $expected */
    private function assertMatrix(User $user, array $expected, string $report = 'term-results'): void
    {
        $actual = [];
        foreach (array_keys($this->c) as $class) {
            $actual[$class] = $this->statusFor($user, $class, $report);
        }
        $this->assertSame($expected, $actual);
    }

    public function test_admins_see_every_class(): void
    {
        $this->assertMatrix($this->makeUser('admin'), ['y10a' => 200, 'y10b' => 200, 'y8' => 200, 'y3' => 200]);
        $this->assertMatrix($this->makeUser('super_admin'), ['y10a' => 200, 'y10b' => 200, 'y8' => 200, 'y3' => 200]);
    }

    public function test_heads_see_only_their_sections(): void
    {
        $this->assertMatrix($this->makeUser('head_of_secondary', 'lower_secondary', 'igcse', 'a_level'), ['y10a' => 200, 'y10b' => 200, 'y8' => 200, 'y3' => 403]);
        $this->assertMatrix($this->makeUser('head_of_primary', 'primary', 'early_years'), ['y10a' => 403, 'y10b' => 403, 'y8' => 403, 'y3' => 200]);
    }

    public function test_deputies_see_their_band_and_all_secondary_only_with_deputy_all_classes(): void
    {
        $lower = $this->makeUser('deputy_lower_secondary', 'lower_secondary');
        $upper = $this->makeUser('deputy_upper_secondary', 'igcse', 'a_level');
        $this->assertMatrix($lower, ['y10a' => 403, 'y10b' => 403, 'y8' => 200, 'y3' => 403]);
        $this->assertMatrix($upper, ['y10a' => 200, 'y10b' => 200, 'y8' => 403, 'y3' => 403]);

        $lower->givePermissionTo('deputy.all_classes');
        $this->assertMatrix($lower->fresh(), ['y10a' => 200, 'y10b' => 200, 'y8' => 200, 'y3' => 403]);
    }

    public function test_homeroom_and_assistant_teachers_see_the_whole_of_their_own_class_only(): void
    {
        $student = $this->enrolStudent($this->c['y10a']);
        $this->allMarks($student, $this->physics, 70);
        $this->allMarks($student, $this->chemistry, 50);

        $homeroom = $this->makeUser('homeroom_teacher', 'igcse');
        $this->makeHomeroom($homeroom, $this->c['y10a']);
        $this->assertMatrix($homeroom, ['y10a' => 200, 'y10b' => 403, 'y8' => 403, 'y3' => 403]);

        $assistant = $this->makeUser('assistant_teacher', 'primary');
        $this->makeHomeroom($assistant, $this->c['y3'], 'assistant');
        $this->assertMatrix($assistant, ['y10a' => 403, 'y10b' => 403, 'y8' => 403, 'y3' => 200]);

        // Their own class in full: every subject, with the overall and rank. The same for a head and a deputy.
        $leaders = [$homeroom, $this->makeUser('head_of_secondary', 'igcse'), $this->makeUser('deputy_upper_secondary', 'igcse')];
        foreach ($leaders as $user) {
            foreach (['term-results' => [], 'marks-sheet' => ['subject_id' => $this->physics->id]] as $report => $more) {
                $page = $this->props($this->actingAs($user)->get($this->reportUrl('results', $report, $this->resultFilters($this->c['y10a']->id, null, $more))));
                $labels = implode('|', array_column($page['columns'], 'label'));
                if ($report === 'term-results') {
                    foreach (['Physics', 'Chemistry', 'Rank'] as $label) {
                        $this->assertStringContainsString($label, $labels);
                    }
                } else {
                    $this->assertContains(70, array_merge(...array_map('array_values', $page['rows']['data'])));
                }
            }
        }
    }

    public function test_a_subject_teacher_sees_only_their_class_and_subject_with_no_overall_or_rank(): void
    {
        $teacher = $this->makeUser('subject_teacher', 'igcse');
        $this->assignTeacher($teacher, $this->c['y10a'], $this->physics);
        $student = $this->enrolStudent($this->c['y10a']);
        $this->allMarks($student, $this->physics, 70);
        $this->allMarks($student, $this->chemistry, 50);

        $this->assertMatrix($teacher, ['y10a' => 200, 'y10b' => 403, 'y8' => 403, 'y3' => 403]);
        $this->assertMatrix($teacher, ['y10a' => 200, 'y10b' => 403, 'y8' => 403, 'y3' => 403], 'marks-sheet');

        $columns = array_column($this->props($this->actingAs($teacher)->get($this->reportUrl('results', 'term-results', $this->resultFilters($this->c['y10a']->id))))['columns'], 'key');
        $this->assertContains('s'.$this->physics->id, $columns);
        $this->assertNotContains('s'.$this->chemistry->id, $columns);
        $this->assertNotContains('rank', $columns);
        $this->assertNotContains('overall', $columns);

        $chem = $this->actingAs($teacher)->get($this->reportUrl('results', 'marks-sheet', $this->resultFilters($this->c['y10a']->id, null, ['subject_id' => $this->chemistry->id])));
        $chem->assertForbidden();
    }

    public function test_a_teacher_assigned_in_another_year_has_no_access_in_this_one(): void
    {
        $teacher = $this->makeUser('subject_teacher', 'igcse');
        $old = AcademicYear::factory()->create(['is_current' => false]);
        $this->assignTeacher($teacher, $this->c['y10a'], $this->physics, $old);

        $this->assertMatrix($teacher, ['y10a' => 403, 'y10b' => 403, 'y8' => 403, 'y3' => 403]);
    }

    public function test_users_without_the_ability_or_who_are_deactivated_get_403_on_every_report_route(): void
    {
        $blocked = [$this->makeUser('parent'), $this->makeUser('exam_reviewer'), $this->makeUser('print_coordinator')];
        $deactivated = $this->makeUser('admin');
        $deactivated->update(['is_active' => false]);

        // The app signs a deactivated account out (a redirect) before a report can even refuse it.
        $this->actingAs($deactivated)->get('/reports/results/term-results')->assertRedirect();
        $this->assertSame(403, ReportScopeProbe::refusal($deactivated));

        foreach ($blocked as $user) {
            foreach (['/reports/results', '/reports/attendance', '/reports/results/term-results', '/reports/results/marks-sheet', '/reports/attendance/assessment-absences'] as $url) {
                $this->actingAs($user)->get($url)->assertForbidden();
            }
        }
        $this->actingAs($this->makeUser('parent'))->get('/reports/exports')->assertForbidden();
    }

    public function test_a_teacher_with_no_classes_gets_an_empty_page_and_no_class_options_never_other_peoples_data(): void
    {
        $teacher = $this->makeUser('subject_teacher', 'igcse');
        $response = $this->actingAs($teacher)->get('/reports/results/term-results')->assertOk();
        $classFilter = collect($this->props($response)['filters'])->firstWhere('key', 'class_id');

        $this->assertSame([], $classFilter['options']);
        $this->assertSame(['Class'], $this->props($response)['missing']);
    }

    public function test_class_dropdowns_list_only_the_classes_in_scope(): void
    {
        $head = $this->makeUser('head_of_primary', 'primary', 'early_years');
        $options = collect($this->props($this->actingAs($head)->get('/reports/results/term-results'))['filters'])->firstWhere('key', 'class_id')['options'];

        $this->assertNotContains((string) $this->c['y10a']->id, array_column($options, 'value'));
        $this->assertContains((string) $this->c['y3']->id, array_column($options, 'value'));
    }
}
