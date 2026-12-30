<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Modules\Assessment\Models\ResultRelease;
use App\Modules\Assessment\Support\StudentLatestResults;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\Term;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ReportsWorld;
use Tests\TestCase;

/** The student profile's "Latest released results" card: who sees it, which snapshots it reads, and that it carries nothing else. */
class StudentLatestResultsTest extends TestCase
{
    use RefreshDatabase;
    use ReportsWorld;

    private Subject $physics;

    private Subject $english;

    private Student $pupil;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        $this->physics = $this->makeSubject('Physics', 'igcse');
        $this->english = $this->makeSubject('English', 'igcse');
        Term::whereKey($this->term->term_id)->update(['start_date' => '2026-01-05', 'end_date' => '2026-04-01']);
        $this->pupil = $this->enrolStudent($this->classOf('Year 10'));
    }

    private function releaseIgcse(?LevelTerm $term = null, array $attributes = []): ResultRelease
    {
        return ResultRelease::factory()->create([...['level_term_id' => ($term ?? $this->term)->id, 'section_id' => Section::where('code', 'igcse')->value('id')], ...$attributes]);
    }

    private function olderTerm(): LevelTerm
    {
        $term = Term::factory()->create(['academic_year_id' => $this->year->id, 'sort_order' => 0, 'name' => 'Term 0', 'start_date' => '2000-01-01', 'end_date' => '2000-03-01']);

        return LevelTerm::factory()->create(['term_id' => $term->id, 'level' => 'secondary', 'status' => 'closed']);
    }

    private function seen(User $viewer): ?array
    {
        return app(StudentLatestResults::class)->for($viewer, $this->pupil);
    }

    /** @return list<string> */
    private function keysOf(mixed $value): array
    {
        $keys = [];
        foreach (is_array($value) ? $value : [] as $k => $v) {
            $keys = [...$keys, ...(is_string($k) ? [$k] : []), ...$this->keysOf($v)];
        }

        return $keys;
    }

    public function test_an_admin_sees_the_newest_released_term_with_subject_mark_and_grade_only(): void
    {
        $older = $this->olderTerm();
        $this->freeze($this->pupil, $this->physics, ['final' => 40, 'grade' => 'E'], $older);
        $this->releaseIgcse($older);
        $this->freeze($this->pupil, $this->physics, ['final' => 55, 'grade' => 'C', 'overall' => 61, 'rank' => 3, 'comment' => 'x', 'parts' => ['cl1' => 1]]);
        $this->freeze($this->pupil, $this->english, ['final' => 72, 'grade' => 'B']);
        $this->releaseIgcse();

        $card = $this->seen($this->makeUser('admin'));

        $this->assertSame(['term', 'rows'], array_keys($card));
        $this->assertSame([['subject' => 'English', 'mark' => 72, 'grade' => 'B'], ['subject' => 'Physics', 'mark' => 55, 'grade' => 'C']], $card['rows']);
        $this->assertStringEndsWith('Term 1', $card['term']);
        $this->assertSame([], array_values(array_intersect(['overall', 'average', 'rank', 'comment', 'comments', 'parts', 'payload'], $this->keysOf($card))));
    }

    public function test_only_the_latest_snapshot_version_of_a_subject_is_shown(): void
    {
        $this->freeze($this->pupil, $this->physics, ['final' => 50, 'grade' => 'D'], null, 1);
        $this->freeze($this->pupil, $this->physics, ['final' => 58, 'grade' => 'C'], null, 2);
        $this->releaseIgcse();

        $this->assertSame([['subject' => 'Physics', 'mark' => 58, 'grade' => 'C']], $this->seen($this->makeUser('admin'))['rows']);
    }

    public function test_an_unreleased_freezing_or_withdrawn_term_shows_nothing(): void
    {
        $this->freeze($this->pupil, $this->physics, ['final' => 55, 'grade' => 'C']);
        $admin = $this->makeUser('admin');
        $this->assertNull($this->seen($admin), 'no release row');

        $release = $this->releaseIgcse(null, ['status' => 'freezing']);
        $this->assertNull($this->seen($admin), 'freezing');

        $release->update(['status' => 'released', 'released_at' => now()]);
        $this->assertNotNull($this->seen($admin));

        $release->update(['withdrawn_at' => now()]);
        $this->assertNull($this->seen($admin), 'withdrawn');
    }

    public function test_a_head_sees_their_own_section_only_and_others_get_null(): void
    {
        $this->freeze($this->pupil, $this->physics, ['final' => 55, 'grade' => 'C']);
        $this->releaseIgcse();

        $this->assertNotNull($this->seen($this->makeUser('head_of_secondary', 'igcse')));
        $this->assertNotNull($this->seen($this->makeUser('deputy_upper_secondary', 'igcse')));
        $this->assertNull($this->seen($this->makeUser('head_of_secondary', 'lower_secondary')), 'a head of another section');
        $this->assertNull($this->seen($this->makeUser('head_of_primary', 'primary')));
        $this->assertNull($this->seen($this->makeUser('subject_teacher', 'igcse')), 'a subject teacher');
        $this->assertNull($this->seen($this->makeUser('homeroom_teacher', 'igcse')), 'a homeroom teacher');
        $this->assertNull($this->seen($this->makeUser('parent')), 'a parent never');
    }

    public function test_the_newest_term_wins_even_when_an_older_term_was_written_to_the_table_later(): void
    {
        $this->freeze($this->pupil, $this->physics, ['final' => 55, 'grade' => 'C']);
        $this->releaseIgcse();
        $older = $this->olderTerm();
        $this->freeze($this->pupil, $this->physics, ['final' => 40, 'grade' => 'E'], $older);
        $this->releaseIgcse($older);

        $this->assertSame([['subject' => 'Physics', 'mark' => 55, 'grade' => 'C']], $this->seen($this->makeUser('admin'))['rows']);
    }

    public function test_a_rating_result_shows_its_descriptor_as_the_grade(): void
    {
        $this->freeze($this->pupil, $this->physics, ['final' => null, 'descriptor' => 'Meeting Expectations']);
        $this->releaseIgcse();

        $this->assertSame([['subject' => 'Physics', 'mark' => null, 'grade' => 'Meeting Expectations']], $this->seen($this->makeUser('admin'))['rows']);
    }

    public function test_another_pupils_results_never_appear_on_this_profile(): void
    {
        $other = $this->enrolStudent($this->classOf('Year 10'));
        $this->freeze($other, $this->english, ['final' => 91, 'grade' => 'A']);
        $this->freeze($this->pupil, $this->physics, ['final' => 55, 'grade' => 'C']);
        $this->releaseIgcse();

        $this->assertSame([['subject' => 'Physics', 'mark' => 55, 'grade' => 'C']], $this->seen($this->makeUser('admin'))['rows']);
    }

    public function test_it_costs_one_results_query_however_many_subjects_and_the_page_prop_carries_nothing_else(): void
    {
        foreach (['Maths', 'Biology', 'Chemistry', 'History', 'Art'] as $name) {
            $this->freeze($this->pupil, $this->makeSubject($name, 'igcse'), ['final' => 60, 'grade' => 'B']);
        }
        $this->freeze($this->pupil, $this->physics, ['final' => 55, 'grade' => 'C']);
        $this->releaseIgcse();
        $head = $this->makeUser('head_of_secondary', 'igcse');

        DB::enableQueryLog();
        $this->seen($head);
        $snapshotQueries = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'result_snapshots'))->count();
        DB::disableQueryLog();
        $this->assertSame(1, $snapshotQueries);

        $props = $this->props($this->actingAs($head)->get(route('students.show', $this->pupil))->assertOk());
        $this->assertSame(6, count($props['resultsCard']['rows']));
        $this->assertSame([], array_values(array_intersect(['overall', 'average', 'rank', 'comment', 'comments', 'parts', 'payload'], $this->keysOf($props['resultsCard']))));
        foreach ($props['resultsCard']['rows'] as $row) {
            $this->assertSame(['subject', 'mark', 'grade'], array_keys($row));
        }
    }

    public function test_the_profile_of_a_pupil_with_nothing_released_has_no_card(): void
    {
        $this->freeze($this->pupil, $this->physics, ['final' => 55, 'grade' => 'C']);
        $props = $this->props($this->actingAs($this->makeUser('admin'))->get(route('students.show', $this->pupil))->assertOk());

        $this->assertNull($props['resultsCard']);
    }
}
