<?php

namespace Tests\Feature\Reporting;

use App\Models\User;
use App\Modules\Assessment\Models\ResultRelease;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\StudentSubject;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\YearGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ReportsWorld;
use Tests\TestCase;

class ResultsReportsTest extends TestCase
{
    use RefreshDatabase;
    use ReportsWorld;

    private SchoolClass $class;

    private Subject $physics;

    private User $admin;

    /** @var array<string, Student> */
    private array $kids = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        $this->class = $this->classOf('Year 10');
        $this->physics = $this->makeSubject('Physics');
        $this->admin = $this->makeUser('admin');
        foreach (['ann' => 80, 'ben' => 60, 'cat' => 60, 'dan' => null] as $name => $value) {
            $this->kids[$name] = $this->enrolStudent($this->class);
            $this->kids[$name]->update(['first_name' => ucfirst($name), 'last_name' => 'Kid']);
            if ($value !== null) {
                $this->allMarks($this->kids[$name], $this->physics, $value);
            }
        }
    }

    private function open(array $more = [], ?User $user = null)
    {
        return $this->actingAs($user ?? $this->admin)->get($this->reportUrl('results', 'term-results', $this->resultFilters($this->class->id, null, $more)));
    }

    /** @return array<string, array<string, mixed>> rows by first name */
    private function rows($response): array
    {
        $rows = [];
        foreach ($this->props($response)['rows']['data'] as $row) {
            $rows[explode(', ', $row['student'])[1]] = $row;
        }

        return $rows;
    }

    public function test_no_data_source_is_reported_before_a_class_is_chosen(): void
    {
        $filters = ['year' => $this->year->id, 'term_id' => $this->term->term_id];
        foreach (['term-results' => [], 'marks-sheet' => ['subject_id' => $this->physics->id]] as $report => $more) {
            $meta = $this->props($this->actingAs($this->admin)->get($this->reportUrl('results', $report, $filters + $more)))['meta'];
            $this->assertNull($meta['source'], $report);
        }

        $chosen = $this->props($this->open())['meta']['source'];
        $this->assertSame('live', $chosen);
    }

    public function test_live_term_shows_computed_finals_with_whole_class_competition_rank(): void
    {
        $response = $this->open()->assertOk();
        $rows = $this->rows($response);
        $props = $this->props($response);

        $this->assertSame('live', $props['meta']['source']);
        $this->assertSame([80, 60, 60], [$rows['Ann']['s'.$this->physics->id], $rows['Ben']['s'.$this->physics->id], $rows['Cat']['s'.$this->physics->id]]);
        $this->assertSame([1, 2, 2, null], [$rows['Ann']['rank'], $rows['Ben']['rank'], $rows['Cat']['rank'], $rows['Dan']['rank']]);
    }

    public function test_rank_covers_the_whole_class_whatever_the_page_sort_or_search(): void
    {
        $searched = $this->rows($this->open(['search' => 'Ben']));
        $this->assertSame(2, $searched['Ben']['rank']);
        $this->assertCount(1, $searched);

        $paged = $this->actingAs($this->admin)->get($this->reportUrl('results', 'term-results', $this->resultFilters($this->class->id) + ['per' => 25, 'sort' => 'student', 'dir' => 'desc']));
        $this->assertSame(['Dan', 'Cat', 'Ben', 'Ann'], array_map(fn ($r) => explode(', ', $r['student'])[1], $this->props($paged)['rows']['data']));
        $this->assertSame(1, collect($this->props($paged)['rows']['data'])->firstWhere('admission', $this->kids['ann']->admission_number)['rank']);
    }

    public function test_a_released_term_reads_snapshots_only_and_never_computes(): void
    {
        $this->freeze($this->kids['ann'], $this->physics, ['final' => 91, 'grade' => 'A*', 'scores' => ['endterm' => 91], 'absent' => [], 'groups' => [], 'parts' => []]);
        $this->release();

        $response = $this->open()->assertOk();
        $rows = $this->rows($response);
        $key = 's'.$this->physics->id;

        $this->assertSame('frozen', $this->props($response)['meta']['source']);
        $this->assertSame(91, $rows['Ann'][$key]);
        // Ben has score rows (60) but no snapshot: shown as not frozen, never computed.
        $this->assertSame('Not frozen', $rows['Ben'][$key]);
        $this->assertNotSame(60, $rows['Ben'][$key]);
    }

    public function test_frozen_follows_the_release_of_the_classs_own_section(): void
    {
        $this->term->update(['status' => 'closed']);
        $source = fn () => $this->props($this->open()->assertOk())['meta']['source'];

        ResultRelease::factory()->create(['level_term_id' => $this->term->id, 'section_id' => Section::where('code', 'a_level')->value('id')]);
        $this->assertNotSame('frozen', $source(), 'another section is out, this class is not');

        $release = ResultRelease::factory()->create(['level_term_id' => $this->term->id, 'section_id' => $this->class->yearGroup->section_id]);
        $this->assertSame('frozen', $source());

        $release->update(['withdrawn_at' => now(), 'withdraw_reason' => 'Checking a grade']);
        $this->assertSame('frozen', $source(), 'a withdrawal hides parents only; staff never see a recompute');

        $release->update(['status' => 'failed']);
        $this->assertNotSame('frozen', $source(), 'a failed freeze is not frozen');
    }

    public function test_a_released_term_ignores_scores_changed_after_the_freeze(): void
    {
        $this->freeze($this->kids['ann'], $this->physics, ['final' => 91, 'grade' => 'A*', 'scores' => ['endterm' => 91], 'absent' => [], 'groups' => [], 'parts' => []]);
        $this->release();
        $this->score($this->kids['ann'], $this->physics, 'endterm', 10);

        $this->assertSame(91, $this->rows($this->open())['Ann']['s'.$this->physics->id]);
    }

    public function test_the_marks_sheet_of_a_released_term_comes_from_the_snapshot_payload(): void
    {
        $this->freeze($this->kids['ann'], $this->physics, ['final' => 91, 'grade' => 'A*', 'scores' => ['cl1' => 90, 'midterm' => 92, 'endterm' => 91], 'absent' => ['cl2'], 'groups' => [], 'parts' => []]);
        $this->release();
        $this->score($this->kids['ann'], $this->physics, 'endterm', 10);

        $response = $this->actingAs($this->admin)->get($this->reportUrl('results', 'marks-sheet', $this->resultFilters($this->class->id, null, ['subject_id' => $this->physics->id])))->assertOk();
        $row = collect($this->props($response)['rows']['data'])->firstWhere('admission', $this->kids['ann']->admission_number);

        $this->assertSame([90, 'Absent', 92, 91, 91], [$row['c_cl1'], $row['c_cl2'], $row['c_midterm'], $row['c_endterm'], $row['final']]);
        $this->assertSame('Not frozen', collect($this->props($response)['rows']['data'])->firstWhere('admission', $this->kids['ben']->admission_number)['final']);
    }

    public function test_the_live_marks_sheet_lists_every_assessment_the_weighted_parts_and_the_rank_in_subject(): void
    {
        $response = $this->actingAs($this->admin)->get($this->reportUrl('results', 'marks-sheet', $this->resultFilters($this->class->id, null, ['subject_id' => $this->physics->id])))->assertOk();
        $props = $this->props($response);
        $keys = array_column($props['columns'], 'key');

        foreach (['rank', 'admission', 'student', 'c_cl1', 'c_cl2', 'c_cl3', 'c_midterm', 'c_endterm', 'p_classwork', 'p_midterm', 'p_endterm', 'final', 'grade', 'missing', 'subjects_taken'] as $key) {
            $this->assertContains($key, $keys);
        }
        $ann = collect($props['rows']['data'])->firstWhere('admission', $this->kids['ann']->admission_number);
        $this->assertSame([80, 1, 80], [$ann['c_cl1'], $ann['rank'], $ann['final']]);
    }

    public function test_an_optional_subject_lists_those_who_take_it_and_anyone_with_a_mark_and_says_how_many_are_hidden(): void
    {
        $optional = $this->makeSubject('French', 'igcse', optional: true);
        StudentSubject::create(['student_id' => $this->kids['ann']->id, 'subject_id' => $optional->id, 'academic_year_id' => $this->year->id, 'class_id' => $this->class->id]);
        $this->allMarks($this->kids['ben'], $optional, 70);

        $response = $this->actingAs($this->admin)->get($this->reportUrl('results', 'marks-sheet', $this->resultFilters($this->class->id, null, ['subject_id' => $optional->id])))->assertOk();
        $admissions = array_column($this->props($response)['rows']['data'], 'admission');
        sort($admissions);
        $expected = [$this->kids['ann']->admission_number, $this->kids['ben']->admission_number];
        sort($expected);

        $this->assertSame($expected, $admissions);
        $this->assertStringContainsString('2 students do not take this subject', implode(' ', $this->props($response)['meta']['notes']));
    }

    public function test_a_student_who_moved_class_still_appears_in_the_old_class_for_that_term(): void
    {
        $other = $this->classOf('Year 10', 'B');
        $this->kids['ben']->enrollments()->update(['status' => 'transferred']);
        Enrollment::factory()->create(['student_id' => $this->kids['ben']->id, 'class_id' => $other->id, 'academic_year_id' => $this->year->id, 'status' => 'active']);

        // Transferred is not on the old sheet (MarkRoster rule), but a promoted student is: the roster is the year's enrolments, not "active now".
        $this->kids['cat']->enrollments()->update(['status' => 'promoted']);
        $rows = $this->rows($this->open());

        $this->assertArrayHasKey('Cat', $rows);
        $this->assertArrayNotHasKey('Ben', $rows);
    }

    public function test_classes_that_do_not_enter_marks_get_a_plain_message_not_an_error(): void
    {
        $early = SchoolClass::whereIn('year_group_id', YearGroup::whereIn('section_id', Section::where('code', 'early_years')->pluck('id'))->pluck('id'))->firstOrFail();

        $response = $this->actingAs($this->admin)->get($this->reportUrl('results', 'term-results', $this->resultFilters($early->id, $this->primaryTerm())))->assertOk();

        $this->assertStringContainsString('later release', $this->props($response)['meta']['problem']);
        $this->assertSame([], $this->props($response)['rows']['data']);
    }
}
