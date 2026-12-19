<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Modules\Assessment\Actions\SaveSkillRatingsAction;
use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Assessment\Models\SkillRating;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use App\Modules\Identity\Models\UserPermissionRevoke;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Permission;
use Tests\Support\MarksWorld;
use Tests\TestCase;

class SkillRatingsTest extends TestCase
{
    use MarksWorld;
    use RefreshDatabase;

    private SchoolClass $class;

    private User $teacher;

    private Student $student;

    private LevelTerm $primary;

    /** @var list<int> */
    private array $skills;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        $this->primary = $this->primaryTerm();
        $this->class = $this->classOf('Nursery', null);
        $this->skills = $this->skillCompetencyIds('Skill-3');
        $this->teacher = $this->makeUser('homeroom_teacher', 'early_years');
        $this->makeHomeroom($this->teacher, $this->class);
        $this->student = $this->enrolStudent($this->class);
    }

    private function save(array $cells, ?User $actor = null, ?SchoolClass $class = null, ?LevelTerm $term = null)
    {
        return $this->postSkills($actor ?? $this->teacher, $class ?? $this->class, $cells, $term ?? $this->primary);
    }

    private function clear(array $cells, ?User $actor = null)
    {
        return $this->postSkills($actor ?? $this->teacher, $this->class, $cells, $this->primary, 'skills/clear');
    }

    private function cell(int $competency, ?string $option, int $version = 0, ?Student $student = null, string $track = 'Skill-3'): array
    {
        return $this->skillCell($student ?? $this->student, $competency, $option === null ? null : $this->skillOption($option, $track), $version);
    }

    private function stored(int $competency, ?Student $student = null): ?SkillRating
    {
        return SkillRating::where(['student_id' => ($student ?? $this->student)->id, 'competency_id' => $competency, 'level_term_id' => $this->primary->id])->first();
    }

    public function test_a_rating_is_saved_with_the_server_setting_who_and_which_version(): void
    {
        $this->save([$this->cell($this->skills[0], 'Secure')])->assertOk()
            ->assertJsonPath('cells.0.status', 'saved')->assertJsonPath('cells.0.version', 1)
            ->assertJsonPath('cells.0.option_id', $this->skillOption('Secure', 'Skill-3'));

        $row = $this->stored($this->skills[0]);
        $this->assertSame([$this->teacher->id, $this->skillOption('Secure', 'Skill-3'), 1], [$row->entered_by, $row->rating_option_id, $row->version]);
        $this->assertSame(1, AuditEvent::where('action', 'skill_rating.created')->count());
    }

    public function test_the_first_rating_locks_the_skill_link_once(): void
    {
        $this->save([$this->cell($this->skills[0], 'Developing')])->assertOk();
        $this->save([$this->cell($this->skills[1], 'Developing')])->assertOk();

        $this->assertSame(1, AuditEvent::where('action', 'assessment.term_link_locked')->count());
        $this->assertNotNull(LevelTermScheme::where('entry_kind', 'skill')->where('year_group_id', $this->class->year_group_id)->firstOrFail()->locked_at);
    }

    public function test_a_resend_keeps_the_version_and_a_change_raises_it(): void
    {
        $this->save([$this->cell($this->skills[0], 'Developing')])->assertOk();
        $this->save([$this->cell($this->skills[0], 'Developing', 1)])->assertOk()->assertJsonPath('cells.0.status', 'saved')->assertJsonPath('cells.0.version', 1);
        $this->assertSame(1, AuditEvent::whereIn('action', ['skill_rating.created', 'skill_rating.updated'])->count());

        $this->save([$this->cell($this->skills[0], 'Secure', 1)])->assertOk()->assertJsonPath('cells.0.version', 2);
        $audit = AuditEvent::where('action', 'skill_rating.updated')->firstOrFail();
        $this->assertSame($this->skillOption('Developing', 'Skill-3'), $audit->before_json['rating_option_id']);
        $this->assertSame($this->skillOption('Secure', 'Skill-3'), $audit->after_json['rating_option_id']);
    }

    public function test_two_writers_on_one_cell_the_second_gets_a_conflict_with_the_current_rating(): void
    {
        $other = $this->makeUser('head_of_primary', 'early_years');
        $this->save([$this->cell($this->skills[0], 'Secure')])->assertOk();

        $this->save([$this->cell($this->skills[0], 'Developing', 0)], $other)->assertOk()
            ->assertJsonPath('cells.0.status', 'conflict')->assertJsonPath('cells.0.option_id', $this->skillOption('Secure', 'Skill-3'));
        $this->assertSame($this->skillOption('Secure', 'Skill-3'), $this->stored($this->skills[0])->rating_option_id);
    }

    public function test_a_blank_never_clears_and_an_option_from_another_scale_is_rejected(): void
    {
        $this->save([$this->cell($this->skills[0], 'Developing')])->assertOk();

        $blank = $this->save([$this->cell($this->skills[0], null, 1)])->assertOk()->assertJsonPath('cells.0.status', 'rejected');
        $this->assertStringContainsString('Clear this rating', $blank->json('cells.0.message'));
        $this->save([$this->cell($this->skills[1], 'Exceeding Expectations', 0, null, 'Skill-4')])->assertOk()->assertJsonPath('cells.0.status', 'rejected');
        $this->save([$this->cell($this->skills[1], 'Proficient', 0, null, 'Skill-4')])->assertOk()->assertJsonPath('cells.0.status', 'rejected');
        $this->save([['student_id' => $this->student->id, 'competency_id' => $this->skills[1], 'option_id' => $this->cpaOption('Proficient'), 'version' => 0]])->assertOk()->assertJsonPath('cells.0.status', 'rejected');

        $this->assertSame($this->skillOption('Developing', 'Skill-3'), $this->stored($this->skills[0])->rating_option_id);
        $this->assertNull($this->stored($this->skills[1]));
    }

    public function test_clearing_keeps_the_row_raises_the_version_and_audits_the_old_option(): void
    {
        $this->save([$this->cell($this->skills[0], 'Secure')])->assertOk();

        $this->clear([['student_id' => $this->student->id, 'competency_id' => $this->skills[0], 'version' => 1]])->assertOk()
            ->assertJsonPath('cells.0.status', 'cleared')->assertJsonPath('cells.0.option_id', null);

        $row = $this->stored($this->skills[0]);
        $this->assertSame([null, 2], [$row->rating_option_id, $row->version]);
        $audit = AuditEvent::where('action', 'skill_rating.cleared')->firstOrFail();
        $this->assertSame($this->skillOption('Secure', 'Skill-3'), $audit->before_json['rating_option_id']);
    }

    public function test_a_clear_with_one_stale_cell_changes_nothing(): void
    {
        $this->save([$this->cell($this->skills[0], 'Secure'), $this->cell($this->skills[1], 'Developing')])->assertOk();

        $this->clear([
            ['student_id' => $this->student->id, 'competency_id' => $this->skills[0], 'version' => 1],
            ['student_id' => $this->student->id, 'competency_id' => $this->skills[1], 'version' => 9],
        ])->assertStatus(409)->assertJsonPath('code', 'conflict');

        $this->assertSame($this->skillOption('Secure', 'Skill-3'), $this->stored($this->skills[0])->rating_option_id);
        $this->assertSame(0, AuditEvent::where('action', 'skill_rating.cleared')->count());
    }

    public function test_who_may_rate_the_homeroom_the_assistant_and_the_primary_leaders_only(): void
    {
        $cells = fn () => [$this->cell($this->skills[0], 'Developing')];

        foreach (['head_of_primary', 'admin', 'super_admin'] as $role) {
            $this->save($cells(), $this->makeUser($role, 'early_years'))->assertOk();
        }
        $this->save($cells())->assertOk();
        $assistant = $this->makeUser('assistant_teacher', 'early_years');
        $this->makeHomeroom($assistant, $this->class, 'assistant');
        $this->save($cells(), $assistant)->assertOk();

        $play = $this->makeSubject('Play', 'early_years');
        $subjectTeacher = $this->makeUser('subject_teacher', 'early_years');
        $this->assignTeacher($subjectTeacher, $this->class, $play);
        $otherHomeroom = $this->makeUser('homeroom_teacher', 'early_years');
        $this->makeHomeroom($otherHomeroom, $this->classOf('Junior', null));

        foreach ([$subjectTeacher, $otherHomeroom, $this->makeUser('head_of_secondary', 'igcse'), $this->makeUser('parent'), User::factory()->create()] as $refused) {
            $this->save($cells(), $refused)->assertForbidden();
        }
    }

    public function test_a_homeroom_teacher_without_the_results_permission_is_refused(): void
    {
        UserPermissionRevoke::create(['user_id' => $this->teacher->id, 'permission_id' => Permission::findByName('results.save')->id]);

        $this->save([$this->cell($this->skills[0], 'Developing')])->assertForbidden();
    }

    public function test_a_competency_of_another_track_or_an_unknown_one_refuses_the_whole_save(): void
    {
        $skill4 = $this->skillCompetencyIds('Skill-4')[0];

        $this->save([$this->cell($this->skills[0], 'Secure'), $this->cell($skill4, 'Secure')])->assertStatus(422)->assertJsonValidationErrors('cells');
        $this->save([$this->cell(999999, 'Secure')])->assertStatus(422);
        $this->assertSame(0, SkillRating::count());
    }

    public function test_students_not_on_this_class_this_year_are_refused(): void
    {
        $other = $this->enrolStudent($this->classOf('Junior', null));
        $left = $this->enrolStudent($this->class, 'left');

        $this->save([$this->cell($this->skills[0], 'Secure', 0, $other)])->assertStatus(422)->assertJsonValidationErrors('cells');
        $this->save([$this->cell($this->skills[0], 'Secure', 0, $left)])->assertStatus(422);
        $this->assertSame(0, SkillRating::count());
    }

    public function test_the_same_cell_twice_in_one_request_and_malformed_requests_are_refused(): void
    {
        $this->actingAs($this->teacher)->postJson('/assessment/skills', [])->assertStatus(422);
        $this->save([$this->cell($this->skills[0], 'Developing'), $this->cell($this->skills[0], 'Secure')])->assertStatus(422)->assertJsonValidationErrors('cells');
        $this->save(array_fill(0, 501, $this->cell($this->skills[0], 'Developing')))->assertStatus(422);
        $this->assertSame(0, SkillRating::count());
    }

    public function test_a_closed_term_is_refused_with_the_locked_code_unless_an_edit_window_is_open(): void
    {
        $this->primary->update(['status' => 'closed']);
        $this->save([$this->cell($this->skills[0], 'Developing')])->assertStatus(423)->assertJsonPath('code', 'locked');
        $this->clear([['student_id' => $this->student->id, 'competency_id' => $this->skills[0], 'version' => 1]])->assertStatus(423);

        $now = Carbon::parse('2026-12-18 10:00:00', 'UTC');
        Carbon::setTestNow($now);
        $this->primary->update(['allow_edit' => true, 'unlock_until' => $now->copy()->addMinute()]);
        $this->save([$this->cell($this->skills[0], 'Developing')])->assertOk();
        Carbon::setTestNow($now->copy()->addMinute());
        $this->save([$this->cell($this->skills[1], 'Developing')])->assertStatus(423);
        Carbon::setTestNow();
        $this->assertSame(1, SkillRating::count());
    }

    public function test_ratings_are_not_tied_to_the_assessment_period(): void
    {
        $this->primaryTerm('monthly');
        $this->save([$this->cell($this->skills[0], 'Developing')])->assertOk();
        $this->primaryTerm('endterm');
        $this->save([$this->cell($this->skills[0], 'Secure', 1)])->assertOk();
    }

    public function test_a_primary_class_or_a_secondary_term_is_refused(): void
    {
        $leader = $this->makeUser('admin');

        $this->save([$this->cell($this->skills[0], 'Developing')], $leader, $this->classOf('Year 3'))->assertStatus(422);
        $this->save([$this->cell($this->skills[0], 'Developing')], $leader, null, $this->term)->assertStatus(422);
        $this->assertSame(0, SkillRating::count());
    }

    public function test_a_deactivated_account_cannot_save_even_if_deactivated_after_the_request_began(): void
    {
        $stale = User::find($this->teacher->id);
        $this->teacher->update(['is_active' => false]);

        $this->save([$this->cell($this->skills[0], 'Developing')])->assertRedirect(route('login'));
        try {
            app(SaveSkillRatingsAction::class)->execute([
                'level_term_id' => $this->primary->id, 'class_id' => $this->class->id,
                'cells' => [$this->cell($this->skills[0], 'Developing')],
            ], $stale);
            $this->fail('Expected a refusal.');
        } catch (AuthorizationException) {
            $this->assertSame(0, SkillRating::count());
        }
    }

    public function test_a_child_who_moves_to_the_other_senior_stream_keeps_the_rating_and_the_new_teacher_can_change_it(): void
    {
        $senior4 = $this->skillCompetencyIds('Skill-4');
        $seniorA = $this->classOf('Senior', 'A');
        $seniorB = $this->classOf('Senior', 'B');
        $teacherA = $this->makeUser('homeroom_teacher', 'early_years');
        $this->makeHomeroom($teacherA, $seniorA);
        $teacherB = $this->makeUser('homeroom_teacher', 'early_years');
        $this->makeHomeroom($teacherB, $seniorB);
        $child = $this->enrolStudent($seniorA);
        $cell = fn (string $option, int $version) => $this->skillCell($child, $senior4[0], $this->skillOption($option, 'Skill-4'), $version);

        $this->save([$cell('Developing', 0)], $teacherA, $seniorA)->assertOk();
        $child->enrollments()->update(['class_id' => $seniorB->id]);

        $this->save([$cell('Meeting Expectations', 1)], $teacherA, $seniorA)->assertStatus(422);
        $this->save([$cell('Meeting Expectations', 1)], $teacherB, $seniorB)->assertOk()->assertJsonPath('cells.0.version', 2);
        $this->assertSame(1, SkillRating::where('student_id', $child->id)->count());
    }
}
