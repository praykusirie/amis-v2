<?php

namespace Tests\Support;

use App\Models\User;
use App\Modules\Assessment\Models\AssessmentScheme;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\ClassStaff;
use App\Modules\Core\Models\CurrentLevelTerm;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\StudentLeaveRequest;
use App\Modules\Core\Models\StudentSubject;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\TeacherAssignment;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\YearGroup;
use App\Modules\Identity\Models\Guardian;
use App\Modules\Identity\Models\StaffProfile;
use App\Modules\Imports\Models\Import;
use Database\Seeders\SectionSeeder;

/**
 * Fake school data for the permission tests: one section with a year group, class, student, subject, guardian and so on,
 * created inside the test's transaction. $level is 'primary' (section "primary") or 'secondary' (section "lower_secondary").
 */
final class World
{
    public Section $section;

    public YearGroup $yearGroup;

    public SchoolClass $schoolClass;

    public AcademicYear $academicYear;

    public Term $term;

    public LevelTerm $levelTerm;

    public Student $student;

    public Subject $subject;

    public AssessmentScheme $scheme;

    public User $teacher;

    public User $homeroom;

    public ClassStaff $classStaff;

    public TeacherAssignment $teacherAssignment;

    public StudentSubject $studentSubject;

    public StudentLeaveRequest $leaveRequest;

    public Guardian $guardian;

    public Import $import;

    public string $role = 'subject_teacher';

    public function __construct(public string $level = 'primary')
    {
        (new SectionSeeder)->run();

        $code = $level === 'primary' ? 'primary' : 'lower_secondary';
        $this->section = Section::where('code', $code)->firstOrFail();
        $this->academicYear = AcademicYear::where('is_current', true)->first()
            ?? AcademicYear::factory()->create(['is_current' => true]);
        $this->term = Term::factory()->create(['academic_year_id' => $this->academicYear->id]);
        $this->levelTerm = LevelTerm::factory()->forLevel($level)->create(['term_id' => $this->term->id]);
        CurrentLevelTerm::firstOrCreate(['level' => $level], ['level_term_id' => $this->levelTerm->id]);
        $this->yearGroup = YearGroup::factory()->create(['section_id' => $this->section->id]);
        $this->schoolClass = SchoolClass::factory()->create(['year_group_id' => $this->yearGroup->id]);
        $this->student = Student::factory()->create();
        Enrollment::factory()->create([
            'student_id' => $this->student->id,
            'academic_year_id' => $this->academicYear->id,
            'class_id' => $this->schoolClass->id,
        ]);
        $this->subject = Subject::factory()->create(['section_id' => $this->section->id]);

        $this->scheme = AssessmentScheme::factory()->create(['section_id' => $this->section->id]);

        $this->teacher = User::factory()->create();
        $this->teacher->assignRole('subject_teacher');
        $this->teacher->sections()->sync([$this->section->id]);

        StaffProfile::factory()->create(['user_id' => $this->teacher->id, 'photo_path' => 'staff-photos/sweep.jpg']);

        $this->homeroom = User::factory()->create();
        $this->homeroom->assignRole('homeroom_teacher');
        $this->homeroom->sections()->sync([$this->section->id]);
        $this->classStaff = ClassStaff::factory()->homeroom()->create(['class_id' => $this->schoolClass->id, 'user_id' => $this->homeroom->id]);

        $this->teacherAssignment = TeacherAssignment::factory()->create([
            'user_id' => $this->teacher->id,
            'class_id' => $this->schoolClass->id,
            'subject_id' => $this->subject->id,
            'academic_year_id' => $this->academicYear->id,
        ]);
        $this->studentSubject = StudentSubject::factory()->create([
            'student_id' => $this->student->id,
            'subject_id' => $this->subject->id,
            'class_id' => $this->schoolClass->id,
            'academic_year_id' => $this->academicYear->id,
        ]);
        $this->leaveRequest = StudentLeaveRequest::factory()->create([
            'student_id' => $this->student->id,
            'class_id' => $this->schoolClass->id,
        ]);
        $this->guardian = Guardian::factory()->create();
        $this->student->guardians()->attach($this->guardian->id, ['relation' => 'Mother', 'is_primary' => true, 'receive_reports' => true]);
        $this->import = Import::factory()->create(['user_id' => User::factory()->create()->id]);
    }

    /** The Section ids a persona of $role is given so the policies can scope it to this world. */
    public function sectionIdsFor(string $role): array
    {
        return match ($role) {
            'head_of_primary' => Section::whereIn('code', ['early_years', 'primary'])->pluck('id')->all(),
            'head_of_secondary', 'deputy_lower_secondary', 'deputy_upper_secondary' => Section::whereIn('code', ['lower_secondary', 'igcse', 'a_level'])->pluck('id')->all(),
            default => [$this->section->id],
        };
    }

    /** Link an acting user to this world's class the way the role would be in school life. */
    public function attach(User $user, string $role): void
    {
        $user->sections()->sync($this->sectionIdsFor($role));
        if (in_array($role, ['homeroom_teacher', 'assistant_teacher'], true)) {
            ClassStaff::factory()->create([
                'class_id' => $this->schoolClass->id,
                'user_id' => $user->id,
                'role' => 'assistant',
            ]);
        }
        if ($role === 'subject_teacher') {
            TeacherAssignment::factory()->create([
                'user_id' => $user->id,
                'class_id' => $this->schoolClass->id,
                'subject_id' => $this->subject->id,
                'academic_year_id' => $this->academicYear->id,
            ]);
        }
    }
}
