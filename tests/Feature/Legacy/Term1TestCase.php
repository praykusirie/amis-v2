<?php

namespace Tests\Feature\Legacy;

use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\YearGroup;
use App\Modules\Legacy\Support\IdMap;
use Database\Seeders\AssessmentSchemeSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Support\LegacyFixture;

/**
 * A small v2 school for the 13c tests: the current year 2026-2027 with Term 1 open at both levels, seeded schemes, and the maps 13a/13b
 * would have written (year, term, students, subjects). The v1 side is the fake legacy copy; the primary side is a fake workbook.
 * Every name here is fake.
 */
abstract class Term1TestCase extends LegacyImportTestCase
{
    protected AcademicYear $year;

    protected Term $term1;

    /** @var array<string, LevelTerm> */
    protected array $lt = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AssessmentSchemeSeeder::class);
        $this->year = AcademicYear::create(['year_label' => '2026-2027', 'start_date' => '2026-08-01', 'end_date' => '2027-07-31', 'is_current' => true]);
        $this->term1 = Term::create(['academic_year_id' => $this->year->id, 'name' => 'Term 1', 'sort_order' => 1, 'start_date' => '2026-08-01', 'end_date' => '2026-12-15']);
        foreach (['primary', 'secondary'] as $level) {
            $this->lt[$level] = LevelTerm::create(['term_id' => $this->term1->id, 'level' => $level, 'status' => 'open']);
        }
        $v1 = new IdMap('v1');
        $v1->put('academic_year', [['legacy_id' => 2, 'new_id' => $this->year->id, 'checksum' => null]]);
        $v1->put('term', [['legacy_id' => 4, 'new_id' => $this->term1->id, 'checksum' => null]]);
    }

    protected function classOf(string $yearGroup): SchoolClass
    {
        return SchoolClass::whereIn('year_group_id', YearGroup::where('name', $yearGroup)->pluck('id'))->orderBy('id')->firstOrFail();
    }

    protected function subject(string $name, string $section, bool $optional = false): Subject
    {
        return Subject::firstOrCreate(['section_id' => Section::where('code', $section)->value('id'), 'name' => $name],
            ['subject_type' => 'Academic', 'is_optional' => $optional, 'is_active' => true]);
    }

    /** A v2 student enrolled this year, mapped from a v1 id (v1 source) or an admission number (primary source). */
    protected function pupil(string|int $legacyId, SchoolClass $class, string $source = 'v1', string $status = 'active'): Student
    {
        $student = Student::factory()->create();
        Enrollment::factory()->create(['student_id' => $student->id, 'class_id' => $class->id, 'academic_year_id' => $this->year->id, 'status' => $status]);
        (new IdMap($source))->put('student', [['legacy_id' => $legacyId, 'new_id' => $student->id, 'checksum' => null]]);

        return $student;
    }

    /** Maps a v1 subject (per section) or a primary subject name to a v2 subject. */
    protected function mapSubject(Subject $subject, string|int $legacyId, string $source = 'v1'): void
    {
        $section = Section::find($subject->section_id)->code;
        (new IdMap($source))->put('subject', [['legacy_id' => $source === 'v1' ? "s{$legacyId}-{$section}" : $legacyId, 'new_id' => $subject->id, 'checksum' => null]]);
    }

    /** @param  array<string, mixed>  $row */
    protected function score(int $id, int $student, int $subject, array $row = []): void
    {
        LegacyFixture::insert('assessment_scores', $row + ['id' => $id, 'student_id' => $student, 'subject_id' => $subject, 'academic_year' => '2026-27', 'term' => 'Term 1',
            'cl1' => 80, 'cl2' => 70, 'cl3' => 90, 'midterm_score' => 60, 'endterm_score' => 75, 'classwork_weight' => 20, 'midterm_weight' => 15, 'endterm_weight' => 38,
            'final_percentage' => 73, 'letter_grade' => 'B', 'academic_year_id' => 2]);
    }

    /** Creates the Term 1 links, as the owner does first. */
    protected function links(): void
    {
        [$code] = $this->v1('term1-links', true);
        $this->assertSame(0, $code);
    }

    /** @return array<string, string> table => rows and content hash, for every table a 13c step may touch */
    protected function everything(): array
    {
        $out = [];
        foreach (['students', 'student_enrollments', 'student_subjects', 'numeric_scores', 'cpa_ratings', 'skill_ratings', 'result_snapshots', 'level_terms', 'level_term_schemes',
            'legacy_id_map', 'audit_events', 'year_group_scheme_defaults'] as $t) {
            $rows = DB::table($t)->get()->map(fn ($r) => (array) $r)->all();
            $out[$t] = count($rows).':'.md5(json_encode($rows));
        }

        return $out;
    }

    /** Runs a v1 step on a signed copy of its review file when there is one to sign. */
    protected function applyV1(string $step, string $file, array $decisions = []): array
    {
        $args = is_file($this->reviewDir.'/'.$file) ? ['--sign-off' => $this->sign($file, $decisions)] : [];

        return $this->v1($step, true, $args);
    }

    protected function applyPrimary(string $step, string $file, array $decisions = []): array
    {
        $args = is_file($this->reviewDir.'/'.$file) ? ['--sign-off' => $this->sign($file, $decisions)] : [];

        return $this->primary($step, true, $args);
    }

    /** @param  array<string, list<list<string>>>  $tabs */
    protected function sheet(array $tabs): void
    {
        LegacyFixture::workbook($this->xlsx, $tabs);
    }
}
