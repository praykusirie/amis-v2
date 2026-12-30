<?php

namespace Tests\Feature\RoleExperience;

use App\Models\User;
use App\Modules\Assessment\Models\NumericScore;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\StudentSubject;
use App\Modules\Core\Models\Subject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\Support\AttendanceWorld;
use Tests\TestCase;

/** What each role is offered (menu) and what the server lets it open or write, on a fake school. Hiding a menu entry is never the security: every page and write is checked on its own. */
class RoleScopedExperienceTest extends TestCase
{
    use AttendanceWorld;
    use RefreshDatabase;

    private Subject $physics;

    private Subject $chemistry;

    private Subject $maths;

    private Subject $music;

    private User $physicsTeacher;

    private User $homeroom10;

    private SchoolClass $y11;

    protected function setUp(): void
    {
        parent::setUp();
        $this->attendanceSetUp();
        $this->y11 = $this->classOf('Year 11');
        $this->physics = $this->makeSubject('Physics');
        $this->chemistry = $this->makeSubject('Chemistry');
        $this->maths = $this->makeSubject('Mathematics', 'primary');
        $this->music = $this->makeSubject('Music', 'primary');
        $this->music->update(['subject_type' => 'CPA']);

        $this->physicsTeacher = $this->makeUser('subject_teacher', 'igcse');
        $this->assignTeacher($this->physicsTeacher, $this->y10, $this->physics);
        $this->homeroom10 = $this->makeUser('homeroom_teacher', 'igcse');
        $this->makeHomeroom($this->homeroom10, $this->y10);
        $this->assignTeacher($this->homeroom10, $this->y10, $this->chemistry);
    }

    /** @return list<string> */
    private function denied(User $user): array
    {
        return $this->actingAs($user)->get('/dashboard')->assertOk()->viewData('page')['props']['navigation']['denied'];
    }

    // ── The menu ──────────────────────────────────────────────────────────────

    public function test_a_secondary_subject_teacher_is_offered_marks_and_subject_comments_only(): void
    {
        $denied = $this->denied($this->physicsTeacher);

        foreach (['school-setup.index', 'school-setup.profile', 'sections.index', 'year-groups.index', 'academic-years.index', 'classes.index', 'assessment.cpa.index', 'assessment.skills.index', 'assessment.class-comments.index', 'assessment.absences.index', 'reports.branding.index'] as $name) {
            $this->assertContains($name, $denied, $name);
        }
        $this->assertNotContains('assessment.marks.index', $denied);
        $this->assertNotContains('assessment.subject-comments.index', $denied);
    }

    public function test_a_teacher_with_no_assignment_is_offered_no_marks_or_comment_screens(): void
    {
        $denied = $this->denied($this->makeUser('subject_teacher', 'igcse'));

        foreach (['assessment.marks.index', 'assessment.subject-comments.index', 'assessment.cpa.index', 'assessment.skills.index', 'assessment.class-comments.index', 'assessment.absences.index'] as $name) {
            $this->assertContains($name, $denied, $name);
        }
    }

    public function test_a_secondary_homeroom_teacher_is_offered_class_comments_but_not_cpa_or_skills(): void
    {
        $denied = $this->denied($this->homeroom10);

        $this->assertNotContains('assessment.class-comments.index', $denied);
        $this->assertNotContains('assessment.marks.index', $denied);
        $this->assertContains('assessment.cpa.index', $denied);
        $this->assertContains('assessment.skills.index', $denied);
    }

    public function test_a_primary_teacher_is_offered_cpa_only_for_a_cpa_subject_she_is_assigned(): void
    {
        $withCpa = $this->makeUser('subject_teacher', 'primary');
        $this->assignTeacher($withCpa, $this->y3, $this->music);
        $withoutCpa = $this->makeUser('subject_teacher', 'primary');
        $this->assignTeacher($withoutCpa, $this->y3, $this->maths);

        $this->assertNotContains('assessment.cpa.index', $this->denied($withCpa));
        $this->assertContains('assessment.cpa.index', $this->denied($withoutCpa));
        $this->assertContains('assessment.subject-comments.index', $this->denied($withCpa));
        $this->assertContains('assessment.skills.index', $this->denied($withCpa));
    }

    public function test_attendance_reports_are_offered_only_to_people_with_attendance_or_marks_entry(): void
    {
        $cpaOnly = $this->makeUser('subject_teacher', 'primary');
        $this->assignTeacher($cpaOnly, $this->y3, $this->music);
        $primaryMarks = $this->makeUser('subject_teacher', 'primary');
        $this->assignTeacher($primaryMarks, $this->y3, $this->maths);

        $this->assertContains('reports.attendance', $this->denied($cpaOnly));
        $this->assertNotContains('reports.attendance', $this->denied($primaryMarks));
        $this->assertNotContains('reports.attendance', $this->denied($this->physicsTeacher));
        $this->assertNotContains('reports.attendance', $this->denied($this->homeroom10));
        $this->assertNotContains('reports.attendance', $this->denied($this->makeUser('admission_officer')));
        $this->assertNotContains('reports.attendance', $this->denied($this->makeUser('head_of_primary', 'primary')));
    }

    public function test_a_cpa_only_teacher_reaches_no_attendance_card_and_only_their_own_class_on_the_one_that_is_left(): void
    {
        $cpaOnly = $this->makeUser('subject_teacher', 'primary');
        $this->assignTeacher($cpaOnly, $this->y3, $this->music);

        $page = $this->actingAs($cpaOnly)->get('/reports/attendance')->assertOk()->viewData('page')['props'];
        $this->assertSame(['assessment-absences'], array_column($page['reports'], 'key'));
        foreach (['attendance-register', 'attendance-snapshot', 'attendance-history'] as $key) {
            $this->actingAs($cpaOnly)->get("/reports/attendance/{$key}")->assertForbidden();
        }
    }

    public function test_the_accountant_is_refused_the_parent_portal_access_page_and_the_office_keeps_it(): void
    {
        $this->actingAs($this->makeUser('accountant'))->get('/portal-access')->assertForbidden();
        $this->assertContains('portal-access.index', $this->denied($this->makeUser('accountant')));
        $this->actingAs($this->makeUser('admission_officer'))->get('/portal-access')->assertOk();
        $this->assertNotContains('portal-access.index', $this->denied($this->makeUser('admission_officer')));
    }

    public function test_heads_keep_their_section_work_and_lose_the_other_levels_screens(): void
    {
        $primary = $this->denied($this->makeUser('head_of_primary', 'primary'));
        $secondary = $this->denied($this->makeUser('head_of_secondary', 'igcse'));

        foreach (['assessment.cpa.index', 'assessment.skills.index', 'assessment.absences.index', 'classes.index', 'assessment.class-comments.index', 'assessment.marks.index'] as $name) {
            $this->assertNotContains($name, $primary, "primary head {$name}");
        }
        $this->assertContains('assessment.subject-comments.index', $primary);
        $this->assertContains('school-setup.index', $primary);
        $this->assertNotContains('assessment.subject-comments.index', $secondary);
        $this->assertNotContains('assessment.marks.index', $secondary);
        $this->assertContains('assessment.cpa.index', $secondary);
        $this->assertContains('assessment.skills.index', $secondary);
        $this->assertContains('school-setup.index', $secondary);
    }

    public function test_an_admin_keeps_school_setup_and_every_entry_screen(): void
    {
        $denied = $this->denied($this->makeUser('admin'));

        foreach (['school-setup.index', 'sections.index', 'year-groups.index', 'academic-years.index', 'classes.index', 'assessment.marks.index', 'assessment.cpa.index', 'assessment.skills.index'] as $name) {
            $this->assertNotContains($name, $denied, $name);
        }
    }

    public function test_office_roles_get_no_entry_screens_or_school_setup(): void
    {
        foreach (['reception', 'accountant'] as $role) {
            if (! Role::where('name', $role)->exists()) {
                continue;
            }
            $denied = $this->denied($this->makeUser($role));
            foreach (['school-setup.index', 'assessment.marks.index', 'assessment.cpa.index', 'assessment.skills.index', 'assessment.absences.index'] as $name) {
                $this->assertContains($name, $denied, "{$role} {$name}");
            }
        }
    }

    // ── Direct addresses ──────────────────────────────────────────────────────

    public function test_school_setup_pages_are_refused_to_everyone_but_admins(): void
    {
        foreach ([$this->physicsTeacher, $this->homeroom10, $this->makeUser('head_of_primary', 'primary'), $this->makeUser('deputy_upper_secondary', 'igcse')] as $user) {
            foreach (['school-setup.index', 'school-setup.profile', 'sections.index', 'year-groups.index'] as $route) {
                $this->actingAs($user)->get(route($route))->assertForbidden();
            }
        }
        $this->actingAs($this->makeUser('admin'))->get(route('school-setup.index'))->assertOk();
    }

    public function test_a_teacher_lists_and_opens_only_the_classes_they_are_linked_to(): void
    {
        $ids = collect($this->actingAs($this->physicsTeacher)->get(route('classes.index'))->assertOk()->viewData('page')['props']['classes'])->pluck('id')->all();
        $this->assertSame([$this->y10->id], $ids);

        $this->actingAs($this->physicsTeacher)->get(route('classes.show', $this->y10))->assertOk();
        $this->actingAs($this->physicsTeacher)->get(route('classes.show', $this->y11))->assertForbidden();
    }

    public function test_a_head_lists_every_class_of_their_section_and_none_of_another(): void
    {
        $head = $this->makeUser('head_of_secondary', 'igcse');
        $rows = $this->actingAs($head)->get(route('classes.index'))->assertOk()->viewData('page')['props']['classes'];

        $this->assertContains($this->y10->id, collect($rows)->pluck('id')->all());
        $this->assertNotContains($this->y3->id, collect($rows)->pluck('id')->all());
        $this->actingAs($head)->get(route('classes.show', $this->y3))->assertForbidden();
    }

    public function test_staff_cannot_open_the_parent_report_cards_page_but_a_parent_can(): void
    {
        $this->actingAs($this->physicsTeacher)->get(route('parent.report-cards.index'))->assertForbidden();
        $this->actingAs($this->makeUser('admin'))->get(route('parent.report-cards.index'))->assertForbidden();
        $this->actingAs($this->makeUser('parent'))->get(route('parent.report-cards.index'))->assertOk();
    }

    public function test_class_comment_pages_refuse_a_class_the_teacher_does_not_own(): void
    {
        $this->actingAs($this->homeroom10)->get('/assessment/comments/class?class_id='.$this->y11->id)->assertForbidden();
        $this->actingAs($this->physicsTeacher)->get('/assessment/comments/subject?class_id='.$this->y11->id)->assertForbidden();
        $this->actingAs($this->physicsTeacher)->get('/assessment/comments/subject?class_id='.$this->y10->id.'&subject_id='.$this->chemistry->id)->assertForbidden();
    }

    // ── Writes: the server decides, whatever the browser sends ───────────────

    public function test_marks_are_refused_for_another_class_another_subject_or_another_section_and_nothing_is_saved(): void
    {
        $own = $this->enrolStudent($this->y10);
        $other = $this->enrolStudent($this->y11);
        $primary = $this->enrolStudent($this->y3);
        $this->postMarks($this->physicsTeacher, $this->y10, $this->physics, [$this->cellFor($own, 'cl1', 7)])->assertOk();

        $this->postMarks($this->physicsTeacher, $this->y11, $this->physics, [$this->cellFor($other, 'cl1', 7)])->assertForbidden();
        $this->postMarks($this->physicsTeacher, $this->y10, $this->chemistry, [$this->cellFor($own, 'cl1', 7)])->assertForbidden();
        $this->postMarks($this->physicsTeacher, $this->y3, $this->maths, [$this->cellFor($primary, 'cl1', 7)])->assertForbidden();

        $this->assertSame(1, NumericScore::count());
    }

    public function test_cpa_and_skill_ratings_are_refused_to_a_secondary_teacher_and_to_a_primary_teacher_of_another_subject(): void
    {
        $student = $this->enrolStudent($this->y3);
        $criterion = $this->criteriaOf('Music') ?: [0];
        $mathsTeacher = $this->makeUser('subject_teacher', 'primary');
        $this->assignTeacher($mathsTeacher, $this->y3, $this->maths);

        $cell = $this->ratingCell($student, $criterion[0], $this->cpaOption('Proficient'));
        $this->postRatings($this->physicsTeacher, $this->y3, $this->music, [$cell])->assertForbidden();
        $this->postRatings($mathsTeacher, $this->y3, $this->music, [$cell])->assertForbidden();
        $this->postSkills($mathsTeacher, $this->y3, [$this->skillCell($student, $this->skillCompetencyIds('Skill-3')[0], $this->skillOption('Proficient', 'Skill-3'))])->assertForbidden();
    }

    public function test_class_comments_and_absences_are_refused_to_staff_who_do_not_own_the_class(): void
    {
        $student = $this->enrolStudent($this->y10);

        $this->actingAs($this->physicsTeacher)->postJson('/assessment/comments/class', [
            'level_term_id' => $this->term->id, 'class_id' => $this->y10->id,
            'cells' => [['student_id' => $student->id, 'class_teacher_notes' => 'A steady term with good effort.', 'version' => 0]],
        ])->assertForbidden();
        $this->actingAs($this->homeroom10)->postJson('/assessment/comments/class', [
            'level_term_id' => $this->term->id, 'class_id' => $this->y11->id,
            'cells' => [['student_id' => $student->id, 'class_teacher_notes' => 'A steady term with good effort.', 'version' => 0]],
        ])->assertForbidden();
    }

    public function test_the_attendance_register_is_refused_for_a_class_the_teacher_does_not_own(): void
    {
        $own = $this->homeroomOf($this->y3);
        $student = $this->enrolStudent($this->y4);

        $this->saveRegister($own, $this->y4, [$this->rowFor($student)])->assertForbidden();
        $this->saveRegister($this->physicsTeacher, $this->y10, [$this->rowFor($this->enrolStudent($this->y10))])->assertForbidden();
    }

    public function test_an_optional_subject_accepts_marks_only_for_the_pupils_who_take_it_and_never_in_another_class(): void
    {
        $art = $this->makeSubject('Art', 'igcse', true);
        $this->assignTeacher($this->physicsTeacher, $this->y10, $art);
        $taker = $this->enrolStudent($this->y10);
        $other = $this->enrolStudent($this->y10);
        StudentSubject::create(['student_id' => $taker->id, 'subject_id' => $art->id, 'class_id' => $this->y10->id, 'academic_year_id' => $this->year->id]);

        $this->postMarks($this->physicsTeacher, $this->y10, $art, [$this->cellFor($other, 'cl1', 70)])->assertStatus(422);
        $this->postMarks($this->physicsTeacher, $this->y10, $art, [$this->cellFor($taker, 'cl1', 70)])->assertOk();
        $this->postMarks($this->physicsTeacher, $this->y11, $art, [$this->cellFor($this->enrolStudent($this->y11), 'cl1', 70)])->assertForbidden();

        $this->assertSame(1, NumericScore::count());
    }
}
