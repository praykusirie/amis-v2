<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Modules\Assessment\Actions\SaveMarksAction;
use App\Modules\Assessment\Actions\StoreSchemeVersionAction;
use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Assessment\Models\NumericScore;
use App\Modules\Assessment\Models\YearGroupSchemeDefault;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\StudentSubject;
use App\Modules\Core\Models\Subject;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\MarksWorld;
use Tests\TestCase;

class SaveMarksTest extends TestCase
{
    use MarksWorld;
    use RefreshDatabase;

    private SchoolClass $class;

    private Subject $subject;

    private User $teacher;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        $this->class = $this->classOf('Year 10');
        $this->subject = $this->makeSubject();
        $this->teacher = $this->makeUser('subject_teacher', 'igcse');
        $this->assignTeacher($this->teacher, $this->class, $this->subject);
        $this->student = $this->enrolStudent($this->class);
    }

    private function save(array $cells, ?User $actor = null)
    {
        return $this->postMarks($actor ?? $this->teacher, $this->class, $this->subject, $cells);
    }

    private function score(string $key = 'cl1'): ?NumericScore
    {
        return $this->storedScore($this->student, $this->subject, $key);
    }

    // ── saving and the server's own fields ───────────────────────────────────

    public function test_a_new_mark_is_saved_and_the_result_comes_back(): void
    {
        $cells = [];
        foreach (['cl1' => 80, 'cl2' => 80, 'cl3' => 80, 'midterm' => 60, 'endterm' => 70] as $key => $value) {
            $cells[] = $this->cellFor($this->student, $key, $value);
        }

        $this->save($cells)->assertOk()
            ->assertJsonPath('cells.0.status', 'saved')->assertJsonPath('cells.0.value', 80)->assertJsonPath('cells.0.version', 1)
            ->assertJsonPath('rows.0.student_id', $this->student->id)->assertJsonPath('rows.0.final', 70)
            ->assertJsonPath('rows.0.grade', 'B')->assertJsonPath('rows.0.parts.classwork', 20)
            ->assertJsonPath('rows.0.parts.midterm', 15)->assertJsonPath('rows.0.parts.endterm', 35);
        $this->assertSame(5, NumericScore::count());
    }

    public function test_the_server_sets_the_enterer_the_version_and_the_status(): void
    {
        $cell = $this->cellFor($this->student, 'cl1', 80) + ['entered_by' => 999, 'status' => 'absent', 'new_version' => 50, 'student' => 'x'];

        $this->save([$cell])->assertOk();

        $score = $this->score();
        $this->assertSame([$this->teacher->id, 1, 'entered'], [$score->entered_by, $score->version, $score->status]);
    }

    public function test_marks_are_checked_as_typed_then_rounded_half_up(): void
    {
        $values = ['99.5' => 100, '0' => 0, '49.4' => 49, '100' => 100, ' 55 ' => 55];
        $keys = ['cl1', 'cl2', 'cl3', 'midterm', 'endterm'];
        $cells = [];
        foreach (array_keys($values) as $i => $typed) {
            $cells[] = $this->cellFor($this->student, $keys[$i], (string) $typed);
        }

        $response = $this->save($cells)->assertOk();

        foreach (array_values($values) as $i => $stored) {
            $response->assertJsonPath("cells.{$i}.status", 'saved')->assertJsonPath("cells.{$i}.value", $stored);
        }
        $this->assertSame('0.00', $this->score('cl2')->value);
        $this->assertSame('entered', $this->score('cl2')->status);
    }

    public function test_values_outside_0_to_100_or_not_numbers_are_rejected_not_clamped(): void
    {
        foreach (['100.4', '100.5', '101', '-1', '-0.4', 'ABS', '50abc', '1e3', 'NaN', ''] as $i => $typed) {
            $this->save([$this->cellFor($this->student, 'cl1', $typed)])->assertOk()
                ->assertJsonPath('cells.0.status', 'rejected')
                ->assertJsonPath('cells.0.value', null);
        }
        $this->assertNull($this->score());
        $response = $this->save([$this->cellFor($this->student, 'cl1', '100.4')]);
        $this->assertStringContainsString('CL1', $response->json('cells.0.message'));
        $this->assertStringContainsString($this->student->first_name, $response->json('cells.0.message'));
    }

    public function test_one_bad_cell_does_not_stop_the_others(): void
    {
        $this->save([$this->cellFor($this->student, 'cl1', '101'), $this->cellFor($this->student, 'cl2', 70)])->assertOk()
            ->assertJsonPath('cells.0.status', 'rejected')->assertJsonPath('cells.1.status', 'saved');
    }

    public function test_a_blank_never_clears_a_saved_mark(): void
    {
        $this->save([$this->cellFor($this->student, 'cl1', 80)])->assertOk();

        $this->save([$this->cellFor($this->student, 'cl1', '', 1)])->assertOk()->assertJsonPath('cells.0.status', 'rejected');
        $this->save([$this->cellFor($this->student, 'cl1', null, 1)])->assertOk()->assertJsonPath('cells.0.status', 'rejected');

        $this->assertSame([80, 1], [(int) $this->score()->value, $this->score()->version]);
    }

    // ── per-cell version check ───────────────────────────────────────────────

    public function test_a_second_writer_on_the_same_cell_gets_a_conflict_with_the_current_mark(): void
    {
        $other = $this->makeUser('subject_teacher', 'igcse');
        $this->assignTeacher($other, $this->class, $this->subject);
        $this->save([$this->cellFor($this->student, 'cl1', 80)])->assertOk();

        $this->save([$this->cellFor($this->student, 'cl1', 90, 0)], $other)->assertOk()
            ->assertJsonPath('cells.0.status', 'conflict')->assertJsonPath('cells.0.value', 80)
            ->assertJsonPath('cells.0.version', 1)->assertJsonPath('cells.0.by', $this->teacher->name)
            ->assertJsonStructure(['cells' => [['at']]]);
        $this->assertSame(80, (int) $this->score()->value);

        $this->save([$this->cellFor($this->student, 'cl1', 90, 1)], $other)->assertJsonPath('cells.0.status', 'saved')->assertJsonPath('cells.0.version', 2);
        $this->save([$this->cellFor($this->student, 'cl1', 85, 1)])->assertJsonPath('cells.0.status', 'conflict')->assertJsonPath('cells.0.value', 90);
        $this->assertSame([90, 2], [(int) $this->score()->value, $this->score()->version]);
    }

    public function test_a_cell_created_by_someone_else_in_between_is_a_conflict_not_an_error(): void
    {
        $other = $this->makeUser('subject_teacher', 'igcse');
        NumericScore::creating(function (NumericScore $score) use ($other): void {
            DB::table('numeric_scores')->insert([
                'student_id' => $score->student_id, 'subject_id' => $score->subject_id, 'level_term_id' => $score->level_term_id,
                'scheme_component_id' => $score->scheme_component_id, 'value' => 70, 'status' => 'entered', 'version' => 1,
                'entered_by' => $other->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        $this->save([$this->cellFor($this->student, 'cl1', 80)])->assertOk()
            ->assertJsonPath('cells.0.status', 'conflict')->assertJsonPath('cells.0.value', 70)->assertJsonPath('cells.0.by', $other->name);
        $this->assertSame(1, NumericScore::count());
    }

    public function test_sending_the_same_value_again_is_saved_once_with_one_audit_entry(): void
    {
        $cell = $this->cellFor($this->student, 'cl1', 80);

        $this->save([$cell])->assertJsonPath('cells.0.version', 1);
        $this->save([$cell])->assertOk()->assertJsonPath('cells.0.status', 'saved')->assertJsonPath('cells.0.version', 1);
        $this->save([$this->cellFor($this->student, 'cl1', 80, 1)])->assertJsonPath('cells.0.version', 1);

        $this->assertSame(1, $this->score()->version);
        $this->assertSame(1, AuditEvent::where('action', 'numeric_score.created')->count());
        $this->assertSame(0, AuditEvent::where('action', 'numeric_score.updated')->count());
    }

    public function test_changes_are_audited_with_the_old_and_new_value(): void
    {
        $this->save([$this->cellFor($this->student, 'cl1', 80)]);
        $this->save([$this->cellFor($this->student, 'cl1', 85, 1)]);

        $event = AuditEvent::where('action', 'numeric_score.updated')->firstOrFail();
        $this->assertSame($this->teacher->id, $event->actor_id);
        $this->assertSame([80, 1], [(int) $event->before_json['value'], $event->before_json['version']]);
        $this->assertSame([85, 2], [(int) $event->after_json['value'], $event->after_json['version']]);
    }

    // ── windows ──────────────────────────────────────────────────────────────

    public function test_a_closed_term_answers_locked_and_writes_nothing(): void
    {
        $this->term->update(['status' => 'closed']);

        $this->save([$this->cellFor($this->student, 'cl1', 80), $this->cellFor($this->student, 'cl2', '999')])
            ->assertStatus(423)->assertJsonPath('code', 'locked')->assertJsonStructure(['message']);
        $this->assertSame(0, NumericScore::count());
        $this->assertSame(0, LevelTermScheme::count());
    }

    public function test_an_edit_window_ends_on_the_exact_second(): void
    {
        $past = $this->pastTerm('2026-12-17 20:59:59');
        $cells = [$this->cellFor($this->student, 'cl1', 80)];

        Carbon::setTestNow('2026-12-17 20:59:58 UTC');
        $this->postMarks($this->teacher, $this->class, $this->subject, $cells, $past)->assertOk()->assertJsonPath('cells.0.status', 'saved');

        Carbon::setTestNow('2026-12-17 20:59:59 UTC');
        $locked = $this->postMarks($this->teacher, $this->class, $this->subject, [$this->cellFor($this->student, 'cl2', 70)], $past);
        $locked->assertStatus(423)->assertJsonPath('code', 'locked');
        $this->assertNull($this->storedScore($this->student, $this->subject, 'cl2', $past));
        // The window is in UTC: 20:59:59 UTC is 23:59:59 in Dar es Salaam.
        $this->assertSame('2026-12-17 23:59:59', Carbon::parse($past->fresh()->unlock_until)->timezone('Africa/Dar_es_Salaam')->format('Y-m-d H:i:s'));
    }

    public function test_a_window_lets_the_assigned_teacher_write_to_that_term_only(): void
    {
        $past = $this->pastTerm('2026-12-18 20:59:59');
        Carbon::setTestNow('2026-12-17 10:00:00 UTC');
        $stranger = $this->makeUser('subject_teacher', 'igcse');

        $this->postMarks($stranger, $this->class, $this->subject, [$this->cellFor($this->student, 'cl1', 80)], $past)->assertForbidden();
        $this->postMarks($this->teacher, $this->class, $this->subject, [$this->cellFor($this->student, 'cl1', 80)], $past)->assertOk();
        $this->assertNull($this->score());
    }

    // ── what a cell may point at ─────────────────────────────────────────────

    public function test_the_first_save_makes_the_link_and_locks_it_with_one_audit_entry(): void
    {
        $this->assertSame(0, LevelTermScheme::count());

        $this->save([$this->cellFor($this->student, 'cl1', 80)])->assertOk();

        $link = LevelTermScheme::firstOrFail();
        $this->assertSame([$this->class->year_group_id, 'default'], [$link->year_group_id, $link->source]);
        $this->assertNotNull($link->locked_at);
        $this->assertSame(1, AuditEvent::where('action', 'assessment.term_link_locked')->count());

        $this->save([$this->cellFor($this->student, 'cl2', 80)])->assertOk();
        $this->assertSame(1, AuditEvent::where('action', 'assessment.term_link_locked')->count());
        $this->assertSame($link->locked_at->toIso8601String(), $link->fresh()->locked_at->toIso8601String());
    }

    public function test_a_save_that_stores_nothing_locks_nothing(): void
    {
        $this->save([$this->cellFor($this->student, 'cl1', '101')])->assertOk()->assertJsonPath('cells.0.status', 'rejected');

        $this->assertNull(LevelTermScheme::first()?->locked_at);
    }

    public function test_a_new_scheme_version_after_the_first_mark_does_not_move_the_link(): void
    {
        $this->save([$this->cellFor($this->student, 'cl1', 80)])->assertOk();
        $old = $this->schemeNamed('IGCSE')->versions()->orderByDesc('version')->firstOrFail();
        app(StoreSchemeVersionAction::class)->execute($this->schemeNamed('IGCSE'), [
            'grade_scale_id' => $old->grade_scale_id, 'missing_policy' => 'zero',
            'components' => $old->components->map->only(['key', 'label', 'group_key', 'weight', 'opens_window'])->all(),
        ], $this->makeUser('admin'));

        $this->assertSame($old->id, LevelTermScheme::firstOrFail()->scheme_version_id);
        // The page the teacher opened before the new version still posts the old columns.
        $oldCell = ['student_id' => $this->student->id, 'component_id' => $old->components->firstWhere('key', 'cl2')->id, 'value' => 70, 'version' => 0];
        $this->save([$oldCell])->assertOk()->assertJsonPath('cells.0.status', 'saved');
    }

    public function test_columns_of_a_version_the_term_does_not_use_are_refused_with_nothing_saved(): void
    {
        $this->save([$this->cellFor($this->student, 'cl1', 80)])->assertOk();
        $foreign = $this->cellFor($this->student, 'endterm', 70, 0, 'A-Level');

        $this->save([$foreign, $this->cellFor($this->student, 'cl2', 70)])->assertStatus(422)->assertJsonValidationErrors('cells');
        $this->save([['component_id' => 999999] + $this->cellFor($this->student, 'cl2', 70)])->assertStatus(422);
        $this->assertSame(1, NumericScore::count());
    }

    public function test_a_year_group_with_no_default_is_refused_by_name(): void
    {
        YearGroupSchemeDefault::where('year_group_id', $this->class->year_group_id)->delete();

        $this->save([$this->cellFor($this->student, 'cl1', 80)])->assertStatus(422)
            ->assertJsonValidationErrors('scheme');
        $this->assertStringContainsString('Year 10', $this->save([$this->cellFor($this->student, 'cl1', 80)])->json('errors.scheme.0'));
        $this->assertSame(0, NumericScore::count());
    }

    public function test_a_subject_of_another_section_or_an_inactive_one_is_refused(): void
    {
        $maths = $this->makeSubject('Maths 8', 'lower_secondary');
        $retired = $this->makeSubject('Latin', 'igcse', false, false);
        foreach ([$maths, $retired] as $subject) {
            $this->assignTeacher($this->teacher, $this->class, $subject);
            $this->postMarks($this->teacher, $this->class, $subject, [$this->cellFor($this->student, 'cl1', 80)])->assertStatus(422);
        }
        $this->assertSame(0, NumericScore::count());
    }

    public function test_primary_classes_and_primary_terms_are_refused_even_for_admins(): void
    {
        $admin = $this->makeUser('admin');
        $primary = $this->classOf('Year 3');
        $science = $this->makeSubject('Science', 'primary');
        $kid = $this->enrolStudent($primary);
        $cell = ['student_id' => $kid->id, 'component_id' => $this->componentId('monthly', 'Primary Numeric'), 'value' => 50, 'version' => 0];

        $this->postMarks($admin, $primary, $science, [$cell])->assertStatus(422);
        $primaryTerm = LevelTerm::where('level', 'primary')->firstOrFail();
        $this->postMarks($admin, $this->class, $this->subject, [$this->cellFor($this->student, 'cl1', 80)], $primaryTerm)->assertStatus(422);
        $this->assertSame(0, NumericScore::count());
    }

    // ── who is on the class ──────────────────────────────────────────────────

    public function test_a_student_who_is_not_in_the_class_refuses_the_whole_save(): void
    {
        $stranger = $this->enrolStudent($this->classOf('Year 10', 'B'));
        $left = $this->enrolStudent($this->class, 'left');

        foreach ([$stranger, $left] as $outsider) {
            $this->save([$this->cellFor($this->student, 'cl1', 80), $this->cellFor($outsider, 'cl1', 80)])
                ->assertStatus(422)->assertJsonValidationErrors('cells');
        }
        $this->assertStringContainsString('No marks were saved', $this->save([$this->cellFor($stranger, 'cl1', 80)])->json('errors.cells.0'));
        $this->assertSame(0, NumericScore::count());
    }

    public function test_a_student_moved_mid_term_keeps_their_marks_and_the_new_teacher_edits_them(): void
    {
        $this->save([$this->cellFor($this->student, 'cl1', 80)])->assertOk();
        $classB = $this->classOf('Year 10', 'B');
        $newTeacher = $this->makeUser('subject_teacher', 'igcse');
        $this->assignTeacher($newTeacher, $classB, $this->subject);
        Enrollment::where('student_id', $this->student->id)->update(['status' => 'transferred']);
        Enrollment::factory()->create(['student_id' => $this->student->id, 'class_id' => $classB->id, 'academic_year_id' => $this->year->id]);

        $this->save([$this->cellFor($this->student, 'cl2', 70)])->assertStatus(422);
        $this->postMarks($newTeacher, $classB, $this->subject, [$this->cellFor($this->student, 'cl1', 85, 1)])->assertOk()
            ->assertJsonPath('cells.0.status', 'saved')->assertJsonPath('cells.0.version', 2);
        $this->assertSame(85, (int) $this->score()->value);
    }

    public function test_an_elective_accepts_only_students_taking_it(): void
    {
        $art = $this->makeSubject('Art', 'igcse', true);
        $this->assignTeacher($this->teacher, $this->class, $art);
        $taker = $this->student;
        $other = $this->enrolStudent($this->class);
        $post = fn (Student $s) => $this->postMarks($this->teacher, $this->class, $art, [$this->cellFor($s, 'cl1', 80)]);

        $post($taker)->assertStatus(422);
        StudentSubject::create(['student_id' => $taker->id, 'subject_id' => $art->id, 'class_id' => $this->class->id, 'academic_year_id' => $this->year->id]);

        $this->postMarks($this->teacher, $this->class, $art, [$this->cellFor($taker, 'cl1', 80), $this->cellFor($other, 'cl1', 80)])->assertStatus(422);
        $post($taker)->assertOk()->assertJsonPath('cells.0.status', 'saved');
        $this->assertSame(1, NumericScore::count());
    }

    public function test_an_elective_in_lower_secondary_follows_the_same_rule(): void
    {
        $class = $this->classOf('Year 8');
        $music = $this->makeSubject('Music', 'lower_secondary', true);
        $kid = $this->enrolStudent($class);
        $admin = $this->makeUser('admin');
        $cell = ['student_id' => $kid->id, 'component_id' => $this->componentId('cl1', 'Lower Secondary'), 'value' => 50, 'version' => 0];

        $this->postMarks($admin, $class, $music, [$cell])->assertStatus(422);
    }

    // ── access ───────────────────────────────────────────────────────────────

    public function test_nobody_else_may_save_into_the_class_and_subject(): void
    {
        $cells = [$this->cellFor($this->student, 'cl1', 80)];
        $otherSubject = $this->makeSubject('Chemistry');
        $deputyOutside = $this->makeUser('deputy_lower_secondary', 'lower_secondary');
        $teacherOther = $this->makeUser('subject_teacher', 'igcse');
        $this->assignTeacher($teacherOther, $this->class, $otherSubject);

        $this->save($cells, $deputyOutside)->assertForbidden();
        $this->save($cells, $teacherOther)->assertForbidden();
        $this->save($cells, $this->makeUser('head_of_primary', 'primary'))->assertForbidden();
        $this->save($cells, User::factory()->create())->assertForbidden();
        $this->assertSame(0, NumericScore::count());
    }

    public function test_a_deactivated_account_cannot_save(): void
    {
        $this->teacher->update(['is_active' => false]);

        $this->save([$this->cellFor($this->student, 'cl1', 80)])->assertRedirect(route('login'));
        $this->assertSame(0, NumericScore::count());
    }

    public function test_an_account_deactivated_after_the_request_began_is_refused_inside_the_save(): void
    {
        $stale = User::find($this->teacher->id); // still active in memory
        $this->teacher->update(['is_active' => false]);

        $this->expectException(AuthorizationException::class);
        try {
            app(SaveMarksAction::class)->execute([
                'level_term_id' => $this->term->id, 'class_id' => $this->class->id, 'subject_id' => $this->subject->id,
                'cells' => [$this->cellFor($this->student, 'cl1', 80)],
            ], $stale);
        } finally {
            $this->assertSame(0, NumericScore::count());
        }
    }

    public function test_an_assignment_from_last_year_does_not_let_a_teacher_save(): void
    {
        $last = AcademicYear::factory()->create(['is_current' => false]);
        $former = $this->makeUser('subject_teacher', 'igcse');
        $this->assignTeacher($former, $this->class, $this->subject, $last);

        $this->save([$this->cellFor($this->student, 'cl1', 80)], $former)->assertForbidden();
    }

    public function test_a_deputy_with_the_all_classes_grant_may_save_anywhere(): void
    {
        $deputy = $this->makeUser('deputy_lower_secondary', 'lower_secondary');
        $deputy->givePermissionTo('deputy.all_classes');

        $this->save([$this->cellFor($this->student, 'cl1', 80)], $deputy->fresh())->assertOk();
    }

    public function test_the_same_cell_twice_in_one_request_is_refused_whole(): void
    {
        $this->save([$this->cellFor($this->student, 'cl1', 80), $this->cellFor($this->student, 'cl1', 90)])
            ->assertStatus(422)->assertJsonValidationErrors('cells');

        $this->assertSame(0, NumericScore::count());
    }

    public function test_malformed_requests_are_refused_before_anything_is_saved(): void
    {
        $base = ['level_term_id' => $this->term->id, 'class_id' => $this->class->id, 'subject_id' => $this->subject->id];
        $cell = $this->cellFor($this->student, 'cl1', 80);
        $many = array_fill(0, 501, $cell);

        $this->actingAs($this->teacher)->postJson('/assessment/marks', $base)->assertStatus(422);
        $this->actingAs($this->teacher)->postJson('/assessment/marks', $base + ['cells' => []])->assertStatus(422);
        $this->actingAs($this->teacher)->postJson('/assessment/marks', $base + ['cells' => $many])->assertStatus(422);
        $this->actingAs($this->teacher)->postJson('/assessment/marks', $base + ['cells' => [['version' => -1] + $cell]])->assertStatus(422);
        $this->actingAs($this->teacher)->postJson('/assessment/marks', $base + ['cells' => [['version' => 'x'] + $cell]])->assertStatus(422);
        $this->actingAs($this->teacher)->postJson('/assessment/marks', ['class_id' => 'x'] + $base + ['cells' => [$cell]])->assertStatus(422);
        $this->assertSame(0, NumericScore::count());
    }
}
