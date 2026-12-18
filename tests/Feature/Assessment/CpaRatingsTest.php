<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Modules\Assessment\Actions\SaveCpaRatingsAction;
use App\Modules\Assessment\Models\CpaRating;
use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Assessment\Models\NumericScore;
use App\Modules\Assessment\Models\SchemeCpaCriterion;
use App\Modules\Assessment\Models\SchemeSubjectYearGroup;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Subject;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Support\MarksWorld;
use Tests\TestCase;

class CpaRatingsTest extends TestCase
{
    use MarksWorld;
    use RefreshDatabase;

    private SchoolClass $class;

    private Subject $music;

    private User $teacher;

    private Student $student;

    private LevelTerm $primary;

    /** @var list<int> */
    private array $criteria;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        $this->primary = $this->primaryTerm();
        $this->class = $this->classOf('Year 3');
        $this->music = Subject::where('name', 'Music')->firstOrFail();
        $this->criteria = $this->criteriaOf('Music');
        $this->teacher = $this->makeUser('subject_teacher', 'primary');
        $this->assignTeacher($this->teacher, $this->class, $this->music);
        $this->student = $this->enrolStudent($this->class);
    }

    private function save(array $cells, ?User $actor = null, ?SchoolClass $class = null, ?Subject $subject = null, ?LevelTerm $term = null)
    {
        return $this->postRatings($actor ?? $this->teacher, $class ?? $this->class, $subject ?? $this->music, $cells, $term ?? $this->primary);
    }

    private function clear(array $cells, ?User $actor = null)
    {
        return $this->postRatings($actor ?? $this->teacher, $this->class, $this->music, $cells, $this->primary, 'cpa/clear');
    }

    private function cell(int $criterion, ?string $option, int $version = 0, ?Student $student = null): array
    {
        return $this->ratingCell($student ?? $this->student, $criterion, $option === null ? null : $this->cpaOption($option), $version);
    }

    private function stored(int $criterion, ?Student $student = null): ?CpaRating
    {
        return CpaRating::where(['student_id' => ($student ?? $this->student)->id, 'criterion_id' => $criterion, 'level_term_id' => $this->primary->id])->first();
    }

    public function test_a_rating_is_saved_with_the_server_setting_who_and_which_version(): void
    {
        $this->save([$this->cell($this->criteria[0], 'Proficient')])->assertOk()
            ->assertJsonPath('cells.0.status', 'saved')->assertJsonPath('cells.0.version', 1)
            ->assertJsonPath('cells.0.option_id', $this->cpaOption('Proficient'));

        $row = $this->stored($this->criteria[0]);
        $this->assertSame([$this->teacher->id, $this->cpaOption('Proficient'), 1], [$row->entered_by, $row->rating_option_id, $row->version]);
        $this->assertSame(1, AuditEvent::where('action', 'cpa_rating.created')->count());
    }

    public function test_the_first_rating_locks_the_cpa_link_once_and_not_the_numeric_one(): void
    {
        $this->save([$this->cell($this->criteria[0], 'Developing')])->assertOk();
        $this->save([$this->cell($this->criteria[1], 'Developing')])->assertOk();

        $this->assertSame(1, AuditEvent::where('action', 'assessment.term_link_locked')->count());
        $this->assertNotNull(LevelTermScheme::where('entry_kind', 'cpa')->firstOrFail()->locked_at);
        $this->assertSame(0, LevelTermScheme::where('entry_kind', 'numeric')->whereNotNull('locked_at')->count());
    }

    public function test_a_resend_keeps_the_version_and_a_change_raises_it(): void
    {
        $this->save([$this->cell($this->criteria[0], 'Developing')])->assertOk();
        $this->save([$this->cell($this->criteria[0], 'Developing', 1)])->assertOk()->assertJsonPath('cells.0.status', 'saved')->assertJsonPath('cells.0.version', 1);
        $this->assertSame(1, AuditEvent::whereIn('action', ['cpa_rating.created', 'cpa_rating.updated'])->count());

        $this->save([$this->cell($this->criteria[0], 'Proficient', 1)])->assertOk()->assertJsonPath('cells.0.version', 2);
        $this->assertSame(1, AuditEvent::where('action', 'cpa_rating.updated')->count());
    }

    public function test_two_teachers_on_one_cell_the_second_gets_a_conflict_with_the_current_rating(): void
    {
        $other = $this->makeUser('head_of_primary', 'primary');
        $this->save([$this->cell($this->criteria[0], 'Proficient')])->assertOk();

        $this->save([$this->cell($this->criteria[0], 'Developing', 0)], $other)->assertOk()
            ->assertJsonPath('cells.0.status', 'conflict')->assertJsonPath('cells.0.option_id', $this->cpaOption('Proficient'));
        $this->assertSame($this->cpaOption('Proficient'), $this->stored($this->criteria[0])->rating_option_id);
    }

    public function test_a_blank_never_clears_and_an_option_from_another_scale_is_rejected(): void
    {
        $this->save([$this->cell($this->criteria[0], 'Developing')])->assertOk();

        $this->save([$this->cell($this->criteria[0], null, 1)])->assertOk()->assertJsonPath('cells.0.status', 'rejected');
        foreach (['Secure', 'Exceeding Expectations', 'Emerging'] as $foreign) {
            $this->save([$this->cell($this->criteria[1], $foreign)])->assertOk()->assertJsonPath('cells.0.status', 'rejected');
        }
        $this->assertSame($this->cpaOption('Developing'), $this->stored($this->criteria[0])->rating_option_id);
        $this->assertNull($this->stored($this->criteria[1]));
    }

    public function test_clearing_keeps_the_row_raises_the_version_and_audits_the_old_option(): void
    {
        $this->save([$this->cell($this->criteria[0], 'Proficient')])->assertOk();

        $this->clear([['student_id' => $this->student->id, 'criterion_id' => $this->criteria[0], 'version' => 1]])->assertOk()
            ->assertJsonPath('cells.0.status', 'cleared')->assertJsonPath('cells.0.option_id', null);

        $row = $this->stored($this->criteria[0]);
        $this->assertSame([null, 2], [$row->rating_option_id, $row->version]);
        $audit = AuditEvent::where('action', 'cpa_rating.cleared')->firstOrFail();
        $this->assertSame($this->cpaOption('Proficient'), $audit->before_json['rating_option_id']);
    }

    public function test_a_clear_with_one_stale_cell_changes_nothing(): void
    {
        $this->save([$this->cell($this->criteria[0], 'Proficient'), $this->cell($this->criteria[1], 'Developing')])->assertOk();

        $this->clear([
            ['student_id' => $this->student->id, 'criterion_id' => $this->criteria[0], 'version' => 1],
            ['student_id' => $this->student->id, 'criterion_id' => $this->criteria[1], 'version' => 9],
        ])->assertStatus(409)->assertJsonPath('code', 'conflict');

        $this->assertSame($this->cpaOption('Proficient'), $this->stored($this->criteria[0])->rating_option_id);
    }

    public function test_who_may_rate_the_assigned_music_teacher_and_the_leaders_only(): void
    {
        $cells = fn () => [$this->cell($this->criteria[0], 'Developing')];

        foreach (['head_of_primary', 'admin', 'super_admin'] as $role) {
            $this->save($cells(), $this->makeUser($role, 'primary'))->assertOk();
        }
        $this->save($cells())->assertOk();

        $maths = $this->makeSubject('Mathematics', 'primary');
        $numericTeacher = $this->makeUser('subject_teacher', 'primary');
        $this->assignTeacher($numericTeacher, $this->class, $maths);
        $homeroom = $this->makeUser('homeroom_teacher', 'primary');
        $this->makeHomeroom($homeroom, $this->class);
        $assistant = $this->makeUser('subject_teacher', 'primary');
        $this->makeHomeroom($assistant, $this->class, 'assistant');
        $musicElsewhere = $this->makeUser('subject_teacher', 'primary');
        $this->assignTeacher($musicElsewhere, $this->classOf('Year 4'), $this->music);

        foreach ([$numericTeacher, $homeroom, $assistant, $musicElsewhere, $this->makeUser('head_of_secondary', 'igcse'), User::factory()->create()] as $refused) {
            $this->save($cells(), $refused)->assertForbidden();
        }
    }

    public function test_a_numeric_teacher_cannot_rate_a_cpa_subject_and_a_cpa_teacher_cannot_enter_marks(): void
    {
        $maths = $this->makeSubject('Mathematics', 'primary');
        $numericTeacher = $this->makeUser('subject_teacher', 'primary');
        $this->assignTeacher($numericTeacher, $this->class, $maths);

        $this->save([$this->cell($this->criteria[0], 'Proficient')], $numericTeacher)->assertForbidden();
        $this->assertSame(0, CpaRating::count());

        // Music is assigned to this teacher, but it is no report subject: marks are refused.
        $this->postMarks($this->teacher, $this->class, $this->music, [$this->cellFor($this->student, 'monthly', 70, 0, 'Primary Numeric')], $this->primary)
            ->assertStatus(422);
        $this->assertSame(0, NumericScore::count());
    }

    public function test_the_subject_must_be_a_cpa_subject_offered_to_the_year_group(): void
    {
        $leader = $this->makeUser('head_of_primary', 'primary');
        $year1 = $this->classOf('Year 1');
        $student = $this->enrolStudent($year1);

        // Music is not offered to Year 1; the same data lists Art and PE there.
        $this->save([$this->cell($this->criteria[0], 'Proficient', 0, $student)], $leader, $year1)->assertStatus(422)->assertJsonValidationErrors('subject_id');
        $art = Subject::where('name', 'Art')->firstOrFail();
        $this->save([$this->ratingCell($student, $this->criteriaOf('Art')[0], $this->cpaOption('Proficient'))], $leader, $year1, $art)->assertOk();
        // A numeric subject is no CPA subject.
        $this->save([$this->cell($this->criteria[0], 'Proficient')], $leader, null, $this->makeSubject('Mathematics', 'primary'))->assertStatus(422);
        $this->assertSame(1, CpaRating::count());
    }

    public function test_a_numeric_subject_is_never_rated_even_if_criteria_were_added_for_it(): void
    {
        $maths = $this->makeSubject('Mathematics', 'primary');
        $numericTeacher = $this->makeUser('subject_teacher', 'primary');
        $this->assignTeacher($numericTeacher, $this->class, $maths);
        $version = $this->schemeNamed('Primary CPA')->versions()->orderByDesc('version')->firstOrFail();
        SchemeSubjectYearGroup::create(['scheme_version_id' => $version->id, 'subject_id' => $maths->id, 'year_group_id' => $this->class->year_group_id]);
        $criterion = SchemeCpaCriterion::create(['scheme_version_id' => $version->id, 'subject_id' => $maths->id, 'name' => 'Odd one', 'sort' => 1]);

        $this->save([$this->cell($criterion->id, 'Proficient')], $numericTeacher, null, $maths)->assertStatus(422)->assertJsonValidationErrors('subject_id');
        $this->assertSame(0, CpaRating::count());
    }

    public function test_a_clear_with_a_plus_signed_id_still_clears_the_right_cell(): void
    {
        $this->save([$this->cell($this->criteria[0], 'Proficient')])->assertOk();

        $this->clear([['student_id' => '+'.$this->student->id, 'criterion_id' => $this->criteria[0], 'version' => 1]])->assertOk()->assertJsonPath('cells.0.option_id', null);
        $this->assertNull($this->stored($this->criteria[0])->rating_option_id);
    }

    public function test_a_criterion_of_another_subject_or_an_unknown_one_refuses_the_whole_save(): void
    {
        $other = $this->criteriaOf('Art')[0];

        $this->save([$this->cell($this->criteria[0], 'Proficient'), $this->cell($other, 'Proficient')])->assertStatus(422)->assertJsonValidationErrors('cells');
        $this->save([$this->cell(999999, 'Proficient')])->assertStatus(422);
        $this->assertSame(0, CpaRating::count());
    }

    public function test_students_not_on_this_class_this_year_are_refused_and_a_moved_student_follows_the_new_class(): void
    {
        $other = $this->enrolStudent($this->classOf('Year 3', 'B'));
        $left = $this->enrolStudent($this->class, 'left');
        $this->save([$this->cell($this->criteria[0], 'Proficient', 0, $other)])->assertStatus(422);
        $this->save([$this->cell($this->criteria[0], 'Proficient', 0, $left)])->assertStatus(422);

        $this->save([$this->cell($this->criteria[0], 'Developing')])->assertOk();
        $newClass = $this->classOf('Year 3', 'B');
        $newTeacher = $this->makeUser('subject_teacher', 'primary');
        $this->assignTeacher($newTeacher, $newClass, $this->music);
        $this->student->enrollments()->update(['class_id' => $newClass->id]);

        $this->save([$this->cell($this->criteria[0], 'Proficient', 1)])->assertStatus(422);
        $this->save([$this->cell($this->criteria[0], 'Proficient', 1)], $newTeacher, $newClass)->assertOk()->assertJsonPath('cells.0.version', 2);
    }

    public function test_a_closed_term_is_refused_with_the_locked_code_unless_an_edit_window_is_open(): void
    {
        $this->primary->update(['status' => 'closed']);
        $this->save([$this->cell($this->criteria[0], 'Developing')])->assertStatus(423)->assertJsonPath('code', 'locked');

        $now = Carbon::parse('2026-12-18 10:00:00', 'UTC');
        Carbon::setTestNow($now);
        $this->primary->update(['allow_edit' => true, 'unlock_until' => $now->copy()->addMinute()]);
        $this->save([$this->cell($this->criteria[0], 'Developing')])->assertOk();
        Carbon::setTestNow($now->copy()->addMinute());
        $this->save([$this->cell($this->criteria[1], 'Developing')])->assertStatus(423);
        Carbon::setTestNow();
    }

    public function test_ratings_are_not_tied_to_the_assessment_period(): void
    {
        $this->primaryTerm('monthly');

        $this->save([$this->cell($this->criteria[0], 'Developing')])->assertOk();
        $this->primaryTerm('endterm');
        $this->save([$this->cell($this->criteria[0], 'Proficient', 1)])->assertOk();
    }

    public function test_a_secondary_term_or_early_years_class_is_refused(): void
    {
        $leader = $this->makeUser('admin');
        $this->save([$this->cell($this->criteria[0], 'Developing')], $leader, null, null, $this->term)->assertStatus(422);
        $this->save([$this->cell($this->criteria[0], 'Developing')], $leader, $this->classOf('Nursery', null))->assertStatus(422);
        $this->assertSame(0, CpaRating::count());
    }

    public function test_malformed_requests_and_too_many_cells_are_refused_with_422(): void
    {
        $this->actingAs($this->teacher)->postJson('/assessment/cpa', [])->assertStatus(422);
        $this->save([$this->cell($this->criteria[0], 'Developing'), $this->cell($this->criteria[0], 'Proficient')])->assertStatus(422);
        $cells = array_fill(0, 501, $this->cell($this->criteria[0], 'Developing'));
        $this->save($cells)->assertStatus(422);
    }

    public function test_a_deactivated_account_cannot_save(): void
    {
        $this->teacher->update(['is_active' => false]);

        $this->save([$this->cell($this->criteria[0], 'Developing')])->assertRedirect(route('login'));
        $this->assertSame(0, CpaRating::count());
    }

    public function test_an_account_deactivated_after_the_request_began_is_refused_inside_the_save(): void
    {
        $stale = User::find($this->teacher->id); // still active in memory
        $this->teacher->update(['is_active' => false]);

        $this->expectException(AuthorizationException::class);
        try {
            app(SaveCpaRatingsAction::class)->execute([
                'level_term_id' => $this->primary->id, 'class_id' => $this->class->id, 'subject_id' => $this->music->id,
                'cells' => [$this->cell($this->criteria[0], 'Developing')],
            ], $stale);
        } finally {
            $this->assertSame(0, CpaRating::count());
        }
    }
}
