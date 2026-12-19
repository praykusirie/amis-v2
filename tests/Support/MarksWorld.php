<?php

namespace Tests\Support;

use App\Models\User;
use App\Modules\Assessment\Models\AssessmentScheme;
use App\Modules\Assessment\Models\NumericScore;
use App\Modules\Assessment\Models\RatingScale;
use App\Modules\Assessment\Models\RatingScaleOption;
use App\Modules\Assessment\Models\SchemeCpaCriterion;
use App\Modules\Assessment\Models\SchemeSkillCompetency;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\ClassStaff;
use App\Modules\Core\Models\CurrentLevelTerm;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\TeacherAssignment;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\YearGroup;
use Database\Seeders\AssessmentSchemeSeeder;
use Database\Seeders\SectionSeeder;
use Database\Seeders\YearGroupSeeder;
use Illuminate\Testing\TestResponse;

/** The school the marks tests share: seeded schemes and defaults, a current open secondary term, and small builders. */
trait MarksWorld
{
    protected AcademicYear $year;

    protected LevelTerm $term;

    protected function worldSetUp(): void
    {
        $this->seed([SectionSeeder::class, YearGroupSeeder::class, AssessmentSchemeSeeder::class]);
        $this->year = AcademicYear::factory()->create(['is_current' => true]);
        $first = Term::factory()->create(['academic_year_id' => $this->year->id, 'sort_order' => 1, 'name' => 'Term 1']);
        foreach (['primary', 'secondary'] as $level) {
            $levelTerm = LevelTerm::factory()->create(['term_id' => $first->id, 'level' => $level, 'status' => 'open']);
            CurrentLevelTerm::create(['level' => $level, 'level_term_id' => $levelTerm->id]);
            if ($level === 'secondary') {
                $this->term = $levelTerm;
            }
        }
    }

    protected function makeUser(string $role, string ...$sections): User
    {
        $user = User::factory()->withConfirmedTwoFactor()->create();
        $user->assignRole($role);
        $user->sections()->sync(Section::whereIn('code', $sections)->pluck('id'));

        return $user;
    }

    protected function classOf(string $yearGroup, ?string $stream = 'A'): SchoolClass
    {
        return SchoolClass::where('stream', $stream)->whereIn('year_group_id', YearGroup::where('name', $yearGroup)->pluck('id'))->firstOrFail();
    }

    protected function makeSubject(string $name = 'Physics', string $section = 'igcse', bool $optional = false, bool $active = true): Subject
    {
        return Subject::firstOrCreate(
            ['section_id' => Section::where('code', $section)->value('id'), 'name' => $name],
            ['subject_type' => 'Academic', 'is_optional' => $optional, 'is_active' => $active],
        );
    }

    protected function enrolStudent(SchoolClass $class, string $status = 'active', ?AcademicYear $year = null): Student
    {
        $student = Student::factory()->create();
        Enrollment::factory()->create([
            'student_id' => $student->id, 'class_id' => $class->id, 'academic_year_id' => ($year ?? $this->year)->id, 'status' => $status,
        ]);

        return $student;
    }

    protected function assignTeacher(User $user, SchoolClass $class, Subject $subject, ?AcademicYear $year = null): TeacherAssignment
    {
        return TeacherAssignment::create([
            'user_id' => $user->id, 'class_id' => $class->id, 'subject_id' => $subject->id, 'academic_year_id' => ($year ?? $this->year)->id,
        ]);
    }

    protected function makeHomeroom(User $user, SchoolClass $class, string $role = 'homeroom'): ClassStaff
    {
        return ClassStaff::create(['class_id' => $class->id, 'user_id' => $user->id, 'role' => $role]);
    }

    protected function schemeNamed(string $name): AssessmentScheme
    {
        return AssessmentScheme::where('name', $name)->firstOrFail();
    }

    protected function componentId(string $key, string $scheme = 'IGCSE'): int
    {
        return (int) $this->schemeNamed($scheme)->versions()->orderByDesc('version')->firstOrFail()
            ->components()->where('key', $key)->value('id');
    }

    /** @return array<string, mixed> one posted cell */
    protected function cellFor(Student $student, string $key, int|string|null $value, int $version = 0, string $scheme = 'IGCSE'): array
    {
        return ['student_id' => $student->id, 'component_id' => $this->componentId($key, $scheme), 'value' => $value, 'version' => $version];
    }

    /** @param  list<array<string, mixed>>  $cells */
    protected function postMarks(User $actor, SchoolClass $class, Subject $subject, array $cells, ?LevelTerm $term = null, string $path = 'marks'): TestResponse
    {
        return $this->actingAs($actor)->postJson("/assessment/{$path}", [
            'level_term_id' => ($term ?? $this->term)->id, 'class_id' => $class->id, 'subject_id' => $subject->id, 'cells' => $cells,
        ]);
    }

    protected function storedScore(Student $student, Subject $subject, string $key, ?LevelTerm $term = null, string $scheme = 'IGCSE'): ?NumericScore
    {
        return NumericScore::where([
            'student_id' => $student->id, 'subject_id' => $subject->id,
            'level_term_id' => ($term ?? $this->term)->id, 'scheme_component_id' => $this->componentId($key, $scheme),
        ])->first();
    }

    /** The open current primary term; its period starts at Monthly. */
    protected function primaryTerm(?string $period = null): LevelTerm
    {
        $term = LevelTerm::where('level', 'primary')->firstOrFail();
        $term->update(['current_assessment' => $period]);

        return $term;
    }

    /** A closed secondary term, optionally with an edit window ending at $until (UTC). */
    protected function pastTerm(?string $until = null): LevelTerm
    {
        $term = Term::factory()->create(['academic_year_id' => $this->year->id, 'sort_order' => 2, 'name' => 'Term 2']);

        return LevelTerm::factory()->create([
            'term_id' => $term->id, 'level' => 'secondary', 'status' => 'closed',
            'allow_edit' => $until !== null, 'unlock_until' => $until,
        ]);
    }

    /** @return list<int> the criteria of a CPA subject in the live Primary CPA version, in printed order */
    protected function criteriaOf(string $subjectName): array
    {
        $version = $this->schemeNamed('Primary CPA')->versions()->orderByDesc('version')->firstOrFail();

        return SchemeCpaCriterion::where('scheme_version_id', $version->id)
            ->where('subject_id', Subject::where('name', $subjectName)->value('id'))->orderBy('sort')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    protected function cpaOption(string $label): int
    {
        return (int) RatingScaleOption::where('label', $label)
            ->whereIn('rating_scale_id', RatingScale::where('name', 'CPA')->pluck('id'))->value('id');
    }

    /** @return array<string, mixed> one posted CPA cell */
    protected function ratingCell(Student $student, int $criterionId, ?int $optionId, int $version = 0): array
    {
        return ['student_id' => $student->id, 'criterion_id' => $criterionId, 'option_id' => $optionId, 'version' => $version];
    }

    /** @param  list<array<string, mixed>>  $cells */
    protected function postRatings(User $actor, SchoolClass $class, Subject $subject, array $cells, ?LevelTerm $term = null, string $path = 'cpa'): TestResponse
    {
        return $this->actingAs($actor)->postJson("/assessment/{$path}", [
            'level_term_id' => ($term ?? $this->primaryTerm())->id, 'class_id' => $class->id, 'subject_id' => $subject->id, 'cells' => $cells,
        ]);
    }

    /** @return list<int> the competencies of the newest version of a skill scheme (Skill-3 or Skill-4), in printed order */
    protected function skillCompetencyIds(string $track): array
    {
        $version = $this->schemeNamed($track)->versions()->orderByDesc('version')->firstOrFail();

        return SchemeSkillCompetency::where('scheme_version_id', $version->id)->orderBy('sort')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    protected function skillOption(string $label, string $track): int
    {
        return (int) RatingScaleOption::where('label', $label)
            ->whereIn('rating_scale_id', RatingScale::where('name', $track)->pluck('id'))->value('id');
    }

    /** @return array<string, mixed> one posted skill cell */
    protected function skillCell(Student $student, int $competencyId, ?int $optionId, int $version = 0): array
    {
        return ['student_id' => $student->id, 'competency_id' => $competencyId, 'option_id' => $optionId, 'version' => $version];
    }

    /** @param  list<array<string, mixed>>  $cells */
    protected function postSkills(User $actor, SchoolClass $class, array $cells, ?LevelTerm $term = null, string $path = 'skills'): TestResponse
    {
        return $this->actingAs($actor)->postJson("/assessment/{$path}", [
            'level_term_id' => ($term ?? $this->primaryTerm())->id, 'class_id' => $class->id, 'cells' => $cells,
        ]);
    }
}
