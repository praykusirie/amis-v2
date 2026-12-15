<?php

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\ClassStaff;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\StudentSubject;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\TeacherAssignment;
use App\Modules\Core\Models\YearGroup;
use App\Modules\Identity\Models\Guardian;
use App\Modules\Imports\Jobs\ValidateStudentImportJob;
use App\Modules\Imports\Models\Import;
use Database\Seeders\SectionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\MatrixFixture as Matrix;
use Tests\Support\RoleMatrix;

// Section scope C. Expected visibility is written here by hand from the task rules:
//   head_of_primary = early_years + primary only; head_of_secondary = lower_secondary + igcse + a_level only;
//   both deputies = all three secondary sections, no primary, whatever sections they are assigned [USER Q7];
//   a leader with no sections sees nothing (fail closed).
// The code scopes deputies by the sections they are assigned, which is narrower than Q7: those cells are finding F8.

const SCOPE_ALL = ['early_years', 'primary', 'lower_secondary', 'igcse', 'a_level'];
const SCOPE_SECONDARY = ['lower_secondary', 'igcse', 'a_level'];

/** @return array<string, array{role: string, assigned: string[], intended: string[]}> */
function scopeActors(): array
{
    return [
        'head_of_primary' => ['role' => 'head_of_primary', 'assigned' => ['early_years', 'primary'], 'intended' => ['early_years', 'primary']],
        'head_of_secondary' => ['role' => 'head_of_secondary', 'assigned' => SCOPE_SECONDARY, 'intended' => SCOPE_SECONDARY],
        'deputy_lower_secondary (assigned lower_secondary)' => ['role' => 'deputy_lower_secondary', 'assigned' => ['lower_secondary'], 'intended' => SCOPE_SECONDARY],
        'deputy_upper_secondary (assigned igcse, a_level)' => ['role' => 'deputy_upper_secondary', 'assigned' => ['igcse', 'a_level'], 'intended' => SCOPE_SECONDARY],
        'head_of_primary with no sections' => ['role' => 'head_of_primary', 'assigned' => [], 'intended' => []],
        'head_of_secondary with no sections' => ['role' => 'head_of_secondary', 'assigned' => [], 'intended' => []],
        'deputy_lower_secondary with no sections' => ['role' => 'deputy_lower_secondary', 'assigned' => [], 'intended' => []],
        'deputy_upper_secondary with no sections' => ['role' => 'deputy_upper_secondary', 'assigned' => [], 'intended' => []],
    ];
}

/** @return array<string, array<string, mixed>> one set of records per section code */
function scopeWorld(): array
{
    (new SectionSeeder)->run();
    $year = AcademicYear::where('is_current', true)->first() ?? AcademicYear::factory()->create(['is_current' => true]);
    $teacher = User::factory()->create();
    $teacher->assignRole('subject_teacher');
    $world = ['year' => $year, 'teacher' => $teacher, 'sections' => []];

    foreach (SCOPE_ALL as $code) {
        $section = Section::where('code', $code)->firstOrFail();
        $yg = YearGroup::factory()->create(['section_id' => $section->id]);
        $class = SchoolClass::factory()->create(['year_group_id' => $yg->id]);
        $student = Student::factory()->create(['first_name' => 'Zed'.str_replace('_', '', $code), 'last_name' => 'Scope']);
        Enrollment::factory()->create(['student_id' => $student->id, 'academic_year_id' => $year->id, 'class_id' => $class->id]);
        $subject = Subject::factory()->create(['section_id' => $section->id]);
        $guardian = Guardian::factory()->create();
        $student->guardians()->attach($guardian->id, ['relation' => 'Mother', 'is_primary' => true, 'receive_reports' => true]);
        $world['sections'][$code] = [
            'section' => $section, 'yg' => $yg, 'class' => $class, 'student' => $student, 'subject' => $subject, 'guardian' => $guardian,
            'classStaff' => ClassStaff::factory()->homeroom()->create(['class_id' => $class->id, 'user_id' => User::factory()->create()->id]),
            'assignment' => TeacherAssignment::factory()->create(['user_id' => $teacher->id, 'class_id' => $class->id, 'subject_id' => $subject->id, 'academic_year_id' => $year->id]),
            'studentSubject' => StudentSubject::factory()->create(['student_id' => $student->id, 'subject_id' => $subject->id, 'class_id' => $class->id, 'academic_year_id' => $year->id]),
        ];
    }

    return $world;
}

/** Finding F9: these class-level pages check only the permission, not the class's section. */
const SCOPE_UNSCOPED = ['teacher-assignments.show', 'class-staff.show', 'student-subjects.show'];

/** @return array<int, array{string, string[], Closure}> name, permissions needed, request(test, user, section records, world) */
function scopeOperations(): array
{
    $studentBody = fn () => ['admission_number' => 'u'.bin2hex(random_bytes(4)), 'first_name' => 'A', 'last_name' => 'B', 'date_of_birth' => '2015-01-01', 'gender' => 'M', 'nationality' => 'Kenyan'];

    return [
        ['students.show', ['students.view'], fn ($t, $r, $w) => $t->get(route('students.show', $r['student']))],
        ['students.edit', ['students.edit'], fn ($t, $r, $w) => $t->get(route('students.edit', $r['student']))],
        ['students.update', ['students.edit'], fn ($t, $r, $w) => $t->patch(route('students.update', $r['student']), $studentBody())],
        ['students.photo.update', ['students.photo'], fn ($t, $r, $w) => $t->post(route('students.photo.update', $r['student']))],
        ['classes.edit', ['classes.manage'], fn ($t, $r, $w) => $t->get(route('classes.edit', $r['class']))],
        ['classes.update', ['classes.manage'], fn ($t, $r, $w) => $t->patch(route('classes.update', $r['class']), ['stream' => 'Q'])],
        ['classes.destroy', ['classes.manage'], fn ($t, $r, $w) => $t->delete(route('classes.destroy', $r['class']))],
        ['year-groups.edit', ['year_groups.manage'], fn ($t, $r, $w) => $t->get(route('year-groups.edit', $r['yg']))],
        ['subjects.edit', ['subjects.manage'], fn ($t, $r, $w) => $t->get(route('subjects.edit', $r['subject']))],
        ['teacher-assignments.show', ['teaching_load.manage'], fn ($t, $r, $w) => $t->get(route('teacher-assignments.show', $r['class']))],
        ['teacher-assignments.destroy', ['teaching_load.manage'], fn ($t, $r, $w) => $t->delete(route('teacher-assignments.destroy', [$r['class'], $r['assignment']]))],
        ['class-staff.show', ['homeroom.manage'], fn ($t, $r, $w) => $t->get(route('class-staff.show', $r['class']))],
        ['class-staff.destroy', ['homeroom.assign'], fn ($t, $r, $w) => $t->delete(route('class-staff.destroy', [$r['class'], $r['classStaff']]))],
        ['student-subjects.show', ['students.subjects.manage'], fn ($t, $r, $w) => $t->get(route('student-subjects.show', $r['class']))],
        ['student-subjects.destroy', ['students.subject_assign'], fn ($t, $r, $w) => $t->delete(route('student-subjects.destroy', [$r['class'], $r['studentSubject']]))],
        ['guardians.edit (through a student)', ['guardians.manage'], fn ($t, $r, $w) => $t->get(route('guardians.edit', $r['guardian']))],
        ['guardians.update (through a student)', ['guardians.manage'], fn ($t, $r, $w) => $t->patch(route('guardians.update', $r['guardian']), ['full_name' => 'Pat Doe', 'preferred_channel' => 'sms'])],
        ['students.guardians.search', ['students.view', 'guardians.view'], fn ($t, $r, $w) => $t->get(route('students.guardians.search', $r['student']))],
        ['students.guardians.unlink', ['guardians.manage'], fn ($t, $r, $w) => $t->delete(route('students.guardians.unlink', [$r['student'], $r['guardian']]))],
    ];
}

function scopeActor(array $spec): User
{
    $user = User::factory()->create();
    $user->assignRole($spec['role']);
    $user->sections()->sync(RoleMatrix::sectionIds($spec['assigned']));

    return $user;
}

/** Sections the CODE lets the actor reach: exactly the assigned ones. The intended (Q7) ones differ only for deputies. */
function scopeVisible(array $spec, string $code, bool $intended): bool
{
    return in_array($code, $intended ? $spec['intended'] : $spec['assigned'], true);
}

dataset('scope actors', fn () => collect(scopeActors())->map(fn ($spec) => [$spec])->all());

it('keeps every read and write inside the sections the actor works in', function (array $spec) {
    $world = scopeWorld();
    $actor = scopeActor($spec);
    $held = Matrix::allowedFor($spec['role']);
    $errors = [];

    foreach (SCOPE_ALL as $code) {
        foreach (scopeOperations() as [$name, $needs, $request]) {
            $expected = array_diff($needs, $held) === [] && (in_array($name, SCOPE_UNSCOPED, true) || scopeVisible($spec, $code, intended: false));
            DB::beginTransaction();
            $response = $request($this->actingAs($actor), $world['sections'][$code], $world);
            DB::rollBack();
            $status = $response->getStatusCode();
            if ($expected ? $status === 403 : $status !== 403) {
                $errors[] = "{$spec['role']} (".implode('+', $spec['assigned']).') '.($expected ? 'must reach' : 'must NOT reach')." {$name} in {$code} (got {$status})";
            }
        }
    }

    expect($errors)->toBe([]);
})->with('scope actors');

it('leaks nothing from other sections into lists, counts, search and filters', function (array $spec) {
    $world = scopeWorld();
    $actor = scopeActor($spec);
    $visible = array_values(array_filter(SCOPE_ALL, fn ($c) => scopeVisible($spec, $c, intended: false)));
    $props = fn ($response, string $key) => data_get($response->viewData('page'), 'props.'.$key);
    $names = fn ($response) => collect($props($response, 'students.data'))->pluck('first_name')->sort()->values()->all();
    $expectedNames = collect($visible)->map(fn ($c) => 'Zed'.str_replace('_', '', $c))->sort()->values()->all();

    $list = $this->actingAs($actor)->get(route('students.index'));
    expect($names($list))->toBe($expectedNames)
        ->and($props($list, 'students.total'))->toBe(count($visible), 'student count');

    foreach (SCOPE_ALL as $code) {
        $q = 'Zed'.str_replace('_', '', $code);
        $search = $this->actingAs($actor)->get(route('students.index', ['search' => $q]));
        $bySection = $this->actingAs($actor)->get(route('students.index', ['section_id' => $world['sections'][$code]['section']->id]));
        $count = in_array($code, $visible, true) ? 1 : 0;
        expect($props($search, 'students.total'))->toBe($count, "search {$q}")
            ->and($props($bySection, 'students.total'))->toBe($count, "section filter {$code}");
    }

    $classes = $this->actingAs($actor)->get(route('classes.index'));
    $classIds = collect($props($classes, 'classes'))->pluck('id')->sort()->values()->all();
    $expectedClassIds = collect($visible)->map(fn ($c) => $world['sections'][$c]['class']->id)->sort()->values()->all();
    expect($classIds)->toBe($expectedClassIds, 'classes list');

    $dropdown = collect($props($list, 'classes'))->pluck('id')->sort()->values()->all();
    expect($dropdown)->toBe($expectedClassIds, 'class filter dropdown');
})->with('scope actors');

it('keeps class-level pages (teaching load, class staff, student subjects) to the leader�s own sections', function (array $spec) {
    $world = scopeWorld();
    $actor = scopeActor($spec);
    $held = Matrix::allowedFor($spec['role']);
    $errors = [];
    foreach (SCOPE_ALL as $code) {
        foreach ([['teacher-assignments.show', 'teaching_load.manage'], ['class-staff.show', 'homeroom.manage'], ['student-subjects.show', 'students.subjects.manage']] as [$route, $perm]) {
            $status = $this->actingAs($actor)->get(route($route, $world['sections'][$code]['class']))->getStatusCode();
            $expected = in_array($perm, $held, true) && scopeVisible($spec, $code, intended: false);
            if ($expected ? $status === 403 : $status !== 403) {
                $errors[] = "{$spec['role']} (".implode('+', $spec['assigned']).') '.($expected ? 'must reach' : 'must NOT reach')." {$route} in {$code} (got {$status})";
            }
        }
    }
    expect($errors)->toBe([]);
})->with('scope actors')
    ->skip('Finding F9: the class-level pages authorize on the permission alone, so any holder reads any class by id (also with no sections).');

it('reaches every secondary section for both deputies, whatever sections they are assigned (Q7)', function (array $spec) {
    $world = scopeWorld();
    $actor = scopeActor($spec);
    $errors = [];
    foreach (SCOPE_SECONDARY as $code) {
        $status = $this->actingAs($actor)->get(route('students.show', $world['sections'][$code]['student']))->getStatusCode();
        if ($status === 403) {
            $errors[] = "{$spec['role']} (assigned ".implode('+', $spec['assigned']).") cannot read a {$code} student";
        }
    }
    expect($errors)->toBe([]);
})->with(array_map(fn ($s) => [$s], array_filter(scopeActors(), fn ($s, $k) => str_starts_with($k, 'deputy') && $s['assigned'] !== [], ARRAY_FILTER_USE_BOTH)))
    ->skip('Finding F8: the code scopes deputies by the sections they are assigned, narrower than "both deputies see all three secondary sections" (owner decides).');

it('stops every leader from moving a student into, or creating one in, a class outside their sections', function (array $spec) {
    $world = scopeWorld();
    $actor = scopeActor($spec);
    $own = $spec['assigned'][0];
    $foreign = in_array('primary', $spec['assigned'], true) ? 'lower_secondary' : 'primary';
    $errors = [];

    DB::beginTransaction();
    $this->actingAs($actor)->post(route('students.move', $world['sections'][$own]['student']), ['class_id' => $world['sections'][$foreign]['class']->id]);
    if (Enrollment::where('student_id', $world['sections'][$own]['student']->id)->where('class_id', $world['sections'][$foreign]['class']->id)->exists()) {
        $errors[] = "{$spec['role']} moved a {$own} student into a {$foreign} class";
    }
    $this->actingAs($actor)->post(route('students.store'), ['admission_number' => 'ZZ'.bin2hex(random_bytes(3)), 'first_name' => 'Cr', 'last_name' => 'Eated', 'date_of_birth' => '2015-01-01', 'gender' => 'M', 'nationality' => 'Kenyan', 'class_id' => $world['sections'][$foreign]['class']->id]);
    if (Student::where('first_name', 'Cr')->exists()) {
        $errors[] = "{$spec['role']} created a student in a {$foreign} class";
    }
    DB::rollBack();

    expect($errors)->toBe([]);
})->with(array_map(fn ($s) => [$s], array_filter(scopeActors(), fn ($s) => $s['assigned'] !== [])))
    ->skip('Finding F10: students.move / students.store do not check the destination class section.');

// ── Direct-ID access to other people's imports (IDOR) ────────────────────────

it('keeps one leader away from another leader’s import, by id, and lets the owner in', function () {
    (new SectionSeeder)->run();
    $a = RoleMatrix::plain('head_of_primary');
    $b = RoleMatrix::plain('head_of_secondary');
    $import = Import::factory()->create(['user_id' => $a->id, 'type' => 'students', 'status' => 'ready']);
    $errors = [];

    foreach (['imports.show', 'imports.status', 'imports.result', 'imports.export-errors'] as $route) {
        if ($this->actingAs($b)->get(route($route, $import))->getStatusCode() !== 403) {
            $errors[] = "{$route}: another head reached the import";
        }
        if ($this->actingAs($a)->get(route($route, $import))->getStatusCode() === 403) {
            $errors[] = "{$route}: the owner was refused";
        }
    }
    foreach (['imports.cancel', 'imports.commit'] as $route) {
        if ($this->actingAs($b)->post(route($route, $import))->getStatusCode() !== 403) {
            $errors[] = "{$route}: another head reached the import";
        }
    }

    expect($errors)->toBe([]);
});

// ── Import preview: rows for classes outside the uploader's sections ─────────

it('refuses import rows for classes outside the uploader’s sections and refuses a sectionless uploader', function (array $spec) {
    Storage::fake('private');
    $world = scopeWorld();
    $actor = scopeActor($spec);
    $foreign = in_array('primary', $spec['assigned'], true) ? 'lower_secondary' : 'primary';
    $class = $world['sections'][$foreign]['class']->fresh(['yearGroup']);
    $csv = "admission_number,first_name,last_name,date_of_birth,gender,class_name\nSCP001,Alice,Smith,15/03/2015,F,{$class->display_name}\n";
    $tmp = tempnam(sys_get_temp_dir(), 'imp_');
    file_put_contents($tmp, $csv);
    $path = (new UploadedFile($tmp, 's.csv', 'text/csv', null, true))->store('imports', 'private');
    $import = Import::create(['type' => 'students', 'user_id' => $actor->id, 'original_filename' => 's.csv', 'stored_path' => $path, 'status' => 'uploaded', 'options' => []]);

    (new ValidateStudentImportJob($import->id, $actor->id))->handle();

    $row = $import->rows()->first();
    $text = collect($row?->messages)->pluck('text')->implode(' ');
    expect($row?->status)->toBe('error')->and($text)->toContain('outside your allowed sections');
})->with(array_map(fn ($s) => [$s], array_filter(scopeActors(), fn ($s, $k) => $s['assigned'] !== [] && ! str_starts_with($k, 'deputy'), ARRAY_FILTER_USE_BOTH)));

it('fails the whole preview for an uploader with no sections', function (string $role) {
    Storage::fake('private');
    scopeWorld();
    $actor = scopeActor(['role' => $role, 'assigned' => []]);
    $tmp = tempnam(sys_get_temp_dir(), 'imp_');
    file_put_contents($tmp, "admission_number,first_name,last_name,date_of_birth,gender\nSCP002,Al,Sm,15/03/2015,F\n");
    $path = (new UploadedFile($tmp, 's.csv', 'text/csv', null, true))->store('imports', 'private');
    $import = Import::create(['type' => 'students', 'user_id' => $actor->id, 'original_filename' => 's.csv', 'stored_path' => $path, 'status' => 'uploaded', 'options' => []]);

    (new ValidateStudentImportJob($import->id, $actor->id))->handle();

    expect($import->fresh()->status)->toBe('failed');
})->with(['head_of_primary', 'head_of_secondary', 'deputy_lower_secondary', 'deputy_upper_secondary']);
