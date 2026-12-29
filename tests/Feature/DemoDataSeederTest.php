<?php

use App\Models\User;
use App\Modules\Assessment\Models\NumericScore;
use App\Modules\Assessment\Services\ParentResults;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\TeacherAssignment;
use App\Modules\Identity\Models\Guardian;
use Database\Seeders\Demo\DemoSchool;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Console\Output\BufferedOutput;

beforeEach(function () {
    Storage::fake('private');
    $this->password = 'demo-'.bin2hex(random_bytes(8));
    config(['demo.profile' => 'small', 'demo.user_password' => $this->password]);
});

it('refuses and writes nothing without the password', function () {
    config(['demo.user_password' => null]);

    expect(fn () => Artisan::call('demo:seed'))->toThrow(RuntimeException::class, 'DEMO_USER_PASSWORD');
    expect(User::count())->toBe(0)->and(DB::table('sections')->count())->toBe(0);
});

it('refuses a database that holds a pupil without the DEMO prefix', function () {
    Student::factory()->create(['admission_number' => 'A-1001']);

    expect(fn () => Artisan::call('demo:seed'))->toThrow(RuntimeException::class, 'does not start with DEMO-');
    expect(User::where('email', 'demo.admin@example.test')->exists())->toBeFalse();
});

// One run, many checks: the seed is the slow part.
it('builds the fake school, and a second run changes nothing', function () {
    // Own buffers: the reference seeders call Artisan themselves, which replaces Artisan::output().
    $buffer = new BufferedOutput;
    expect(Artisan::call('demo:seed', [], $buffer))->toBe(0);
    $output = $buffer->fetch();

    expect($output)->toContain('database: '.DB::connection()->getDatabaseName())
        ->toContain('5 sections released by the release job')
        ->not->toContain($this->password);

    // Shape: 29 x 2 pupils, one class of 4, one of 1, one empty.
    expect(DB::table('classes')->count())->toBe(32)
        ->and(DB::table('subjects')->count())->toBe(62)
        ->and(Student::count())->toBe(63)
        ->and(DB::table('student_enrollments')->count())->toBe(64)
        ->and(DB::table('class_staff')->count())->toBe(62)
        ->and(DB::table('teacher_assignments')->count())->toBe(368)
        ->and(DB::table('staff_profiles')->count())->toBe(55)
        ->and(DB::table('school_closures')->count())->toBe(4)
        ->and(DB::table('daily_attendance_trash')->count())->toBe(1)
        ->and(DB::table('result_releases')->where('status', 'released')->count())->toBe(5)
        ->and(DB::table('result_corrections')->count())->toBe(1)
        ->and(DB::table('report_card_terms')->where('mode', 'closed')->count())->toBe(5)
        ->and(DB::table('student_leave_requests')->pluck('status')->sort()->values()->all())->toBe(['approved', 'pending', 'pending', 'rejected'])
        ->and(Student::where('status', 'left')->count())->toBe(1)
        ->and(DB::table('student_enrollments')->where('status', 'transferred')->count())->toBe(1);

    // Exactly the planned families: an extra link would show a parent someone else's child.
    $links = array_sum(array_map(fn (array $f) => count($f['children']) * ($f['second'] ? 2 : 1), DemoSchool::small()->families()));
    expect(DB::table('guardian_student')->count())->toBe($links);

    // Term 2: marks in some classes only, the card gate shut.
    $term2 = DB::table('level_terms')->join('terms', 'terms.id', '=', 'level_terms.term_id')->where('terms.sort_order', 2)
        ->join('academic_years', 'academic_years.id', '=', 'terms.academic_year_id')->where('academic_years.is_current', true)
        ->where('level_terms.status', 'open')->pluck('level_terms.id');
    expect($term2)->toHaveCount(2)->and(NumericScore::whereIn('level_term_id', $term2)->where('status', 'entered')->count())->toBeGreaterThan(0);

    // Nothing real: names, emails, phones.
    expect(Student::where('last_name', 'not like', 'Demo%')->count())->toBe(0)
        ->and(User::where('email', 'not like', '%@example.test')->count())->toBe(0)
        ->and(Guardian::where('phone', 'not like', '+255000000%')->count())->toBe(0);

    // Photos are on the private disk; some staff keep the placeholder.
    $photos = DB::table('students')->whereNotNull('photo_path')->pluck('photo_path')
        ->concat(DB::table('staff_profiles')->whereNotNull('photo_path')->pluck('photo_path'));
    expect($photos)->not->toBeEmpty()->and(DB::table('staff_profiles')->whereNull('photo_path')->count())->toBe(11);
    $photos->each(fn (string $path) => Storage::disk('private')->assertExists($path));

    // Every subject has two teachers or more.
    $teachers = DB::table('teacher_assignments as t')->join('subjects as s', 's.id', '=', 't.subject_id')->get(['s.name', 't.user_id'])
        ->groupBy('name')->map(fn ($rows) => $rows->pluck('user_id')->unique()->count());
    expect($teachers->min())->toBeGreaterThanOrEqual(2);

    // Everyone signs in with the password from the environment.
    foreach (['admin', 'head.primary', 'head.secondary', 'deputy.lower', 'deputy.upper', 'print.primary', 'print.secondary', 'reception', 'accountant', 'teacher01', 'parent001'] as $who) {
        $user = User::where('email', "demo.{$who}@example.test")->firstOrFail();
        expect(Hash::check($this->password, $user->password))->toBeTrue("{$who} cannot sign in");
    }

    // Section scope per role.
    $user = fn (string $who) => User::where('email', "demo.{$who}@example.test")->firstOrFail();
    $pupilOf = fn (string $code) => Student::whereIn('id', DB::table('student_enrollments as e')->join('classes as c', 'c.id', '=', 'e.class_id')
        ->join('year_groups as y', 'y.id', '=', 'c.year_group_id')->join('sections as s', 's.id', '=', 'y.section_id')
        ->where('s.code', $code)->where('e.status', 'active')->select('e.student_id'))->firstOrFail();
    $primaryPupil = $pupilOf('primary');
    $lowerPupil = $pupilOf('lower_secondary');
    $upperPupil = $pupilOf('a_level');
    $sees = fn (string $who, Student $pupil) => Gate::forUser($user($who))->allows('view', $pupil);

    expect($sees('head.primary', $primaryPupil))->toBeTrue()->and($sees('head.primary', $lowerPupil))->toBeFalse()
        ->and($sees('head.secondary', $lowerPupil))->toBeTrue()->and($sees('head.secondary', $primaryPupil))->toBeFalse()
        // A deputy with any section reaches all of secondary (User::scopedSections), never primary.
        ->and($sees('deputy.lower', $upperPupil))->toBeTrue()->and($sees('deputy.lower', $primaryPupil))->toBeFalse()
        ->and($sees('deputy.upper', $upperPupil))->toBeTrue()->and($sees('deputy.upper', $primaryPupil))->toBeFalse()
        ->and($sees('admin', $upperPupil))->toBeTrue()->and($sees('parent001', $primaryPupil))->toBeFalse()
        ->and($user('deputy.lower')->hasRole('exam_reviewer'))->toBeTrue()
        ->and($user('print.primary')->can('examinations.print'))->toBeTrue()->and($user('print.primary')->can('results.save'))->toBeFalse()
        ->and($user('accountant')->can('accounts.manage'))->toBeTrue()->and($user('accountant')->can('results.save'))->toBeFalse()
        ->and($user('reception')->can('admission.manage'))->toBeTrue()->and($user('reception')->can('results.save'))->toBeFalse()
        ->and($user('teacher45')->can('results.save'))->toBeTrue()
        ->and(TeacherAssignment::where('user_id', $user('teacher45')->id)->count())->toBe(0)
        ->and($user('teacher46')->is_active)->toBeFalse();

    // A primary teacher enters marks for an assigned class and subject only.
    // teacher07 is the Year 2A homeroom teacher.
    $assignment = TeacherAssignment::where('user_id', $user('teacher07')->id)->whereNotNull('subject_id')->firstOrFail();
    $mine = SchoolClass::with('yearGroup.section')->findOrFail($assignment->class_id);
    $year6 = SchoolClass::with('yearGroup.section')->whereHas('yearGroup', fn ($q) => $q->where('name', 'Year 6'))->firstOrFail();
    $maths = Subject::where('section_id', $year6->yearGroup->section_id)->where('name', 'Mathematics')->firstOrFail();
    $enters = fn (SchoolClass $class, Subject $subject) => Gate::forUser($user('teacher07'))->allows('enterMarks', [NumericScore::class, $class, $subject, $assignment->academic_year_id]);
    expect($enters($mine, Subject::findOrFail($assignment->subject_id)))->toBeTrue()->and($enters($year6, $maths))->toBeFalse();

    // A parent sees their own children's results and no one else's.
    $guardian = Guardian::with('students')->whereNotNull('user_id')->whereHas('students', fn ($q) => $q->where('status', 'active'), '>=', 2)->orderBy('id')->firstOrFail();
    $parent = User::findOrFail($guardian->user_id);
    $seen = array_keys(app(ParentResults::class)->forGuardian($parent, Student::pluck('id')->all()));
    expect($seen)->not->toBeEmpty()->and(array_diff($seen, $guardian->students->pluck('id')->all()))->toBe([]);

    // A second run adds nothing and changes nothing.
    $snapshot = fn () => collect(['users', 'students', 'numeric_scores', 'daily_attendance', 'result_snapshots', 'audit_events', 'guardians', 'level_terms'])
        ->mapWithKeys(fn (string $table) => [$table => [DB::table($table)->count(), DB::table($table)->max($table === 'audit_events' ? 'created_at' : 'updated_at')]])->all();
    $before = $snapshot();

    expect(Artisan::call('demo:seed', [], $buffer))->toBe(0)->and($buffer->fetch())->toContain('already seeded');
    expect($snapshot())->toEqual($before);
});

it('describes the same classes the database gets', function () {
    expect(array_keys(DemoSchool::small()->classes))->toBe(array_keys(DemoSchool::full()->classes));
});
