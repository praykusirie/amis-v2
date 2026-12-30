<?php

namespace Tests\Feature\Core;

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\StudentSubject;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\YearGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** One pupil, several optional subjects in one save. */
class BulkStudentSubjectTest extends TestCase
{
    use RefreshDatabase;

    private Section $section;

    private SchoolClass $class;

    private AcademicYear $year;

    private Student $student;

    /** @var array<string, Subject> */
    private array $subject = [];

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->section = Section::factory()->create(['code' => 'igcse', 'name' => 'IGCSE']);
        $yearGroup = YearGroup::factory()->create(['section_id' => $this->section->id, 'name' => 'Year 10']);
        $this->class = SchoolClass::factory()->create(['year_group_id' => $yearGroup->id, 'stream' => 'A']);
        $this->year = AcademicYear::factory()->create(['is_current' => true]);
        $this->student = Student::factory()->create();
        Enrollment::factory()->create(['student_id' => $this->student->id, 'class_id' => $this->class->id, 'academic_year_id' => $this->year->id]);

        foreach (['French', 'Art', 'Music'] as $name) {
            $this->subject[$name] = Subject::factory()->optional()->create(['section_id' => $this->section->id, 'name' => $name]);
        }
        $this->subject['Mathematics'] = Subject::factory()->create(['section_id' => $this->section->id, 'name' => 'Mathematics']);
    }

    private function actor(bool $inSection = true): User
    {
        Permission::firstOrCreate(['name' => 'students.subject_assign']);
        $user = User::factory()->create(['is_active' => true]);
        $user->givePermissionTo('students.subject_assign');
        if ($inSection) {
            $user->sections()->attach($this->section->id);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user;
    }

    /** @param  list<string>  $names */
    private function enrol(User $actor, array $names, ?Student $student = null)
    {
        return $this->actingAs($actor)->post(route('student-subjects.store', $this->class), [
            'student_id' => ($student ?? $this->student)->id,
            'academic_year_id' => $this->year->id,
            'subject_ids' => array_map(fn (string $n) => $this->subject[$n]->id, $names),
        ]);
    }

    public function test_three_optional_subjects_are_saved_in_one_go(): void
    {
        $this->enrol($this->actor(), ['French', 'Art', 'Music'])->assertSessionHas('message', '3 added, 0 already existed.');

        $this->assertSame(3, StudentSubject::where('student_id', $this->student->id)->count());
        $this->assertSame(3, AuditEvent::where('action', 'student_subject.assigned')->count());
    }

    public function test_subjects_the_pupil_already_has_are_skipped_and_counted(): void
    {
        $actor = $this->actor();
        $this->enrol($actor, ['Art']);
        $this->enrol($actor, ['French', 'Art', 'Music'])->assertSessionHas('message', '2 added, 1 already existed.');

        $this->assertSame(3, StudentSubject::count());
    }

    public function test_a_subject_that_is_not_optional_refuses_the_whole_save(): void
    {
        $this->enrol($this->actor(), ['French', 'Mathematics'])->assertSessionHasErrors('assignment');

        $this->assertStringContainsString('Mathematics', session('errors')->first('assignment'));
        $this->assertSame(0, StudentSubject::count());
    }

    public function test_a_pupil_who_is_not_enrolled_in_the_class_is_refused(): void
    {
        $stranger = Student::factory()->create();

        $this->enrol($this->actor(), ['French', 'Art'], $stranger)->assertSessionHasErrors('assignment');

        $this->assertSame(0, StudentSubject::count());
    }

    public function test_an_actor_outside_the_class_section_is_refused_and_nothing_is_saved(): void
    {
        $this->enrol($this->actor(inSection: false), ['French', 'Art'])->assertSessionHasErrors('assignment');

        $this->assertSame(0, StudentSubject::count());
    }

    public function test_a_save_that_loses_the_unique_key_race_counts_as_already_existed_not_an_error(): void
    {
        $student = $this->student;
        $year = $this->year;
        $class = $this->class;
        $french = $this->subject['French'];
        $raced = false;
        StudentSubject::creating(function (StudentSubject $row) use (&$raced, $student, $year, $class, $french): void {
            if (! $raced && $row->subject_id === $french->id) {
                $raced = true;
                DB::table('student_subjects')->insert([
                    'student_id' => $student->id, 'subject_id' => $french->id, 'class_id' => $class->id,
                    'academic_year_id' => $year->id, 'assigned_at' => now(), 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });

        $this->enrol($this->actor(), ['French', 'Art', 'Music'])
            ->assertRedirect()
            ->assertSessionHas('message', '2 added, 1 already existed.');

        $this->assertTrue(StudentSubject::where('subject_id', $this->subject['Art']->id)->exists());
        $this->assertTrue(StudentSubject::where('subject_id', $this->subject['Music']->id)->exists());
    }

    public function test_the_single_subject_form_still_works(): void
    {
        $this->actingAs($this->actor())->post(route('student-subjects.store', $this->class), [
            'student_id' => $this->student->id,
            'academic_year_id' => $this->year->id,
            'subject_id' => $this->subject['French']->id,
        ])->assertSessionHas('message');

        $this->assertSame(1, StudentSubject::count());
    }

    public function test_too_many_subjects_or_none_are_refused(): void
    {
        $actor = $this->actor();

        $this->actingAs($actor)->post(route('student-subjects.store', $this->class), [
            'student_id' => $this->student->id,
            'academic_year_id' => $this->year->id,
            'subject_ids' => range(1, 21),
        ])->assertSessionHasErrors('subject_ids');

        $this->actingAs($actor)->post(route('student-subjects.store', $this->class), [
            'student_id' => $this->student->id,
            'academic_year_id' => $this->year->id,
        ])->assertSessionHasErrors('subject_id');

        $this->assertSame(0, StudentSubject::count());
    }
}
