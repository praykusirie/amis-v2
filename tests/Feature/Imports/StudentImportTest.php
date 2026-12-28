<?php

namespace Tests\Feature\Imports;

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\YearGroup;
use App\Modules\Identity\Models\Guardian;
use App\Modules\Imports\Jobs\CleanupOldImportsJob;
use App\Modules\Imports\Jobs\CommitStudentImportJob;
use App\Modules\Imports\Jobs\ValidateStudentImportJob;
use App\Modules\Imports\Models\Import;
use App\Modules\Imports\Models\ImportRow;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    Storage::fake('private');
});

function importUser(): User
{
    $user = User::factory()->create();
    $user->assignRole('admission_officer');
    $user->givePermissionTo(['students.add', 'guardians.manage']);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $user;
}

function makeYear(): AcademicYear
{
    return AcademicYear::factory()->create(['is_current' => true]);
}

function makeClass(AcademicYear $year, ?Section $section = null): SchoolClass
{
    $sec = $section ?? Section::factory()->create(['code' => 'primary', 'name' => 'Primary']);
    $yg = YearGroup::factory()->create(['section_id' => $sec->id, 'name' => 'Year 3', 'separate_stream' => true]);

    return SchoolClass::factory()->create(['year_group_id' => $yg->id, 'stream' => 'A', 'is_active' => true]);
}

function csvUpload(string $csv, string $name = 'students.csv'): UploadedFile
{
    $tmp = tempnam(sys_get_temp_dir(), 'imp_');
    file_put_contents($tmp, $csv);

    return new UploadedFile($tmp, $name, 'text/csv', null, true);
}

// ── R3: Header aliases ────────────────────────────────────────────────────────

test('header_aliases_for_all_three_layouts', function () {
    $year = makeYear();
    $class = makeClass($year);

    // v2 layout
    $v2 = "admission_number,first_name,last_name,date_of_birth,gender,class_name\n";
    $v2 .= "AMI001,Alice,Smith,15/03/2015,F,Year 3 A\n";

    // v1 layout
    $v1 = "admission_no,full_name,dob,gender\n";
    $v1 .= "AMI002,Bob Jones,22/07/2014,M\n";

    // Primary layout
    $primary = "AdmissionNo,FirstName,LastName,DOB,Gender,CurrentClass\n";
    $primary .= "AMI003,Carol,Lee,01/01/2015,F,Year 3 A\n";

    foreach ([$v2, $v1, $primary] as $i => $csv) {
        $file = csvUpload($csv, 'students.csv');
        $path = $file->store('imports', 'private');
        $user = importUser();

        $import = Import::create([
            'type' => 'students',
            'user_id' => $user->id,
            'original_filename' => 'test.csv',
            'stored_path' => $path,
            'status' => 'uploaded',
            'options' => ['default_class_id' => $class->id],
        ]);

        (new ValidateStudentImportJob($import->id, $user->id))->handle();
        $import->refresh();

        // For v1 (index 1) no class column so default class is used; status may be new or warning
        $rows = $import->rows;
        expect($rows)->not->toBeEmpty("Layout $i should produce at least one row");
        // All rows should NOT be error (class is set via default)
        $errRows = $rows->where('status', 'error')->filter(function ($r) {
            return collect($r->messages)->contains(fn ($m) => str_contains($m['text'] ?? '', 'Admission number is required'));
        });
        expect($errRows)->toBeEmpty("Layout $i should not have admission_number errors");
    }
});

// ── R4: DOB parsing ────────────────────────────────────────────────────────────

test('dob_day_first_and_impossible_date', function () {
    $year = makeYear();
    $class = makeClass($year);
    $user = importUser();

    $csv = "admission_number,first_name,last_name,date_of_birth,gender,class_name\n";
    $csv .= "AMI001,Alice,Smith,31/02/2015,F,Year 3 A\n"; // impossible date
    $csv .= "AMI002,Bob,Jones,15/03/2050,M,Year 3 A\n";   // future date

    $file = csvUpload($csv);
    $path = $file->store('imports', 'private');

    $import = Import::create([
        'type' => 'students',
        'user_id' => $user->id,
        'original_filename' => 'test.csv',
        'stored_path' => $path,
        'status' => 'uploaded',
        'options' => [],
    ]);

    (new ValidateStudentImportJob($import->id, $user->id))->handle();

    $rows = $import->rows()->get();

    // AMI001: impossible date → error message
    $row1 = $rows->firstWhere(fn ($r) => ($r->payload['admission_number'] ?? '') === 'AMI001');
    expect($row1->status)->toBe('error');
    $texts = collect($row1->messages)->pluck('text')->implode(' ');
    expect($texts)->toContain('31/02/2015');

    // AMI002: future date → error
    $row2 = $rows->firstWhere(fn ($r) => ($r->payload['admission_number'] ?? '') === 'AMI002');
    expect($row2->status)->toBe('error');
    $texts2 = collect($row2->messages)->pluck('text')->implode(' ');
    expect($texts2)->toContain('future');
});

// ── R4: Duplicate within file ─────────────────────────────────────────────────

test('duplicate_within_the_file', function () {
    $year = makeYear();
    $class = makeClass($year);
    $user = importUser();

    $csv = "admission_number,first_name,last_name,date_of_birth,gender,class_name\n";
    $csv .= "AMI001,Alice,Smith,15/03/2015,F,Year 3 A\n";
    $csv .= "AMI001,Bob,Jones,22/07/2014,M,Year 3 A\n"; // duplicate

    $file = csvUpload($csv);
    $path = $file->store('imports', 'private');

    $import = Import::create([
        'type' => 'students',
        'user_id' => $user->id,
        'original_filename' => 'test.csv',
        'stored_path' => $path,
        'status' => 'uploaded',
        'options' => [],
    ]);

    (new ValidateStudentImportJob($import->id, $user->id))->handle();

    $rows = $import->rows()->orderBy('row_number')->get();
    expect($rows)->toHaveCount(2);
    expect($rows[0]->status)->not->toBe('error'); // first occurrence is fine
    expect($rows[1]->status)->toBe('error');
    expect(collect($rows[1]->messages)->pluck('text')->implode(' '))->toContain('Duplicate');
});

// ── R5: Duplicate existing student ───────────────────────────────────────────

test('duplicate_existing_student', function () {
    $year = makeYear();
    $class = makeClass($year);
    $user = importUser();

    Student::factory()->create(['admission_number' => 'AMI001']);

    $csv = "admission_number,first_name,last_name,date_of_birth,gender,class_name\n";
    $csv .= "AMI001,Alice,Smith,15/03/2015,F,Year 3 A\n";

    $file = csvUpload($csv);
    $path = $file->store('imports', 'private');

    $import = Import::create([
        'type' => 'students',
        'user_id' => $user->id,
        'original_filename' => 'test.csv',
        'stored_path' => $path,
        'status' => 'uploaded',
        'options' => [],
    ]);

    (new ValidateStudentImportJob($import->id, $user->id))->handle();

    $row = $import->rows()->first();
    expect($row->status)->toBe('duplicate');
});

// ── R4: Class not allowed for head ───────────────────────────────────────────

test('class_not_allowed_for_a_head', function () {
    $year = makeYear();

    // Create two sections: primary and secondary
    $primarySection = Section::factory()->create(['code' => 'primary', 'name' => 'Primary']);
    $secondarySection = Section::factory()->create(['code' => 'lower_secondary', 'name' => 'Lower Secondary']);

    $primaryYg = YearGroup::factory()->create(['section_id' => $primarySection->id, 'name' => 'Year 3', 'separate_stream' => true]);
    $secondaryYg = YearGroup::factory()->create(['section_id' => $secondarySection->id, 'name' => 'Year 7', 'separate_stream' => true]);

    $primaryClass = SchoolClass::factory()->create(['year_group_id' => $primaryYg->id, 'stream' => 'A', 'is_active' => true]);
    $secondaryClass = SchoolClass::factory()->create(['year_group_id' => $secondaryYg->id, 'stream' => 'A', 'is_active' => true]);

    // Head of primary — only primary section
    $head = User::factory()->create();
    $head->assignRole('head_of_primary');
    $head->sections()->attach($primarySection->id);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $csv = "admission_number,first_name,last_name,date_of_birth,gender,class_name\n";
    $csv .= "AMI001,Alice,Smith,15/03/2015,F,Year 7 A\n"; // secondary class — not allowed

    $file = csvUpload($csv);
    $path = $file->store('imports', 'private');

    $import = Import::create([
        'type' => 'students',
        'user_id' => $head->id,
        'original_filename' => 'test.csv',
        'stored_path' => $path,
        'status' => 'uploaded',
        'options' => [],
    ]);

    (new ValidateStudentImportJob($import->id, $head->id))->handle();

    $row = $import->rows()->first();
    expect($row->status)->toBe('error');
    expect(collect($row->messages)->pluck('text')->implode(' '))->toContain('outside your allowed sections');
});

// ── R4: Head with no sections refused ────────────────────────────────────────

test('head_with_no_sections_refused', function () {
    makeYear();

    $head = User::factory()->create();
    $head->assignRole('head_of_primary');
    // No sections attached
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $csv = "admission_number,first_name,last_name,date_of_birth,gender\n";
    $csv .= "AMI001,Alice,Smith,15/03/2015,F\n";

    $file = csvUpload($csv);
    $path = $file->store('imports', 'private');

    $import = Import::create([
        'type' => 'students',
        'user_id' => $head->id,
        'original_filename' => 'test.csv',
        'stored_path' => $path,
        'status' => 'uploaded',
        'options' => [],
    ]);

    (new ValidateStudentImportJob($import->id, $head->id))->handle();

    $import->refresh();
    expect($import->status)->toBe('failed');
    expect($import->rows()->count())->toBe(0);
});

// ── R6: Guardian matched inside file and against existing ─────────────────────

test('guardian_matched_inside_file_and_against_existing_guardian', function () {
    $year = makeYear();
    $class = makeClass($year);
    $user = importUser();

    // Existing guardian in DB
    $dbGuardian = Guardian::factory()->create([
        'full_name' => 'Jane DB',
        'phone' => '0712000001',
        'phone_e164' => '+255712000001',
        'email' => null,
    ]);

    $csv = "admission_number,first_name,last_name,date_of_birth,gender,class_name,guardian1_name,guardian1_phone\n";
    $csv .= "AMI001,Alice,Smith,15/03/2015,F,Year 3 A,Jane DB,0712000001\n"; // matches DB guardian
    $csv .= "AMI002,Bob,Jones,22/07/2014,M,Year 3 A,Jane DB,0712000001\n";   // in-file sibling

    $file = csvUpload($csv);
    $path = $file->store('imports', 'private');

    $import = Import::create([
        'type' => 'students',
        'user_id' => $user->id,
        'original_filename' => 'test.csv',
        'stored_path' => $path,
        'status' => 'uploaded',
        'options' => [],
    ]);

    (new ValidateStudentImportJob($import->id, $user->id))->handle();

    $rows = $import->rows()->orderBy('row_number')->get();

    // Both rows should have matched_guardian_id pointing to $dbGuardian
    foreach ($rows as $row) {
        expect($row->payload['guardian1']['matched_guardian_id'] ?? null)->toBe($dbGuardian->id);
    }
});

// ── R6b: Two siblings sharing a phone → one guardian created ─────────────────

test('two_siblings_in_same_import_share_one_guardian', function () {
    $year = makeYear();
    $class = makeClass($year);
    $user = importUser();

    $csv = "admission_number,first_name,last_name,date_of_birth,gender,class_name,guardian1_name,guardian1_phone\n";
    $csv .= "AMI001,Alice,Smith,15/03/2015,F,Year 3 A,Parent One,0712111111\n";
    $csv .= "AMI002,Bob,Smith,22/07/2014,M,Year 3 A,Parent One,0712111111\n";

    $file = csvUpload($csv);
    $path = $file->store('imports', 'private');

    $import = Import::create([
        'type' => 'students',
        'user_id' => $user->id,
        'original_filename' => 'test.csv',
        'stored_path' => $path,
        'status' => 'uploaded',
        'options' => [],
    ]);

    (new ValidateStudentImportJob($import->id, $user->id))->handle();
    $import->refresh();
    $import->update(['status' => 'ready']);
    (new CommitStudentImportJob($import->id, $user->id))->handle();

    // Exactly one guardian must have been created
    expect(Guardian::where('phone_e164', '+255712111111')->count())->toBe(1);

    $guardian = Guardian::where('phone_e164', '+255712111111')->first();
    $student1 = Student::where('admission_number', 'AMI001')->first();
    $student2 = Student::where('admission_number', 'AMI002')->first();

    // Both students linked to that one guardian
    expect($student1->guardians()->where('guardian_id', $guardian->id)->exists())->toBeTrue();
    expect($student2->guardians()->where('guardian_id', $guardian->id)->exists())->toBeTrue();
});

// ── R6c: Three rows sharing one guardian → one guardian created ───────────────

test('three_siblings_in_same_import_share_one_guardian', function () {
    $year = makeYear();
    $class = makeClass($year);
    $user = importUser();

    $csv = "admission_number,first_name,last_name,date_of_birth,gender,class_name,guardian1_name,guardian1_phone\n";
    $csv .= "AMI001,Alice,Smith,15/03/2015,F,Year 3 A,Shared Parent,0712222222\n";
    $csv .= "AMI002,Bob,Smith,22/07/2014,M,Year 3 A,Shared Parent,0712222222\n";
    $csv .= "AMI003,Carol,Smith,10/05/2013,F,Year 3 A,Shared Parent,0712222222\n";

    $file = csvUpload($csv);
    $path = $file->store('imports', 'private');

    $import = Import::create([
        'type' => 'students',
        'user_id' => $user->id,
        'original_filename' => 'test.csv',
        'stored_path' => $path,
        'status' => 'uploaded',
        'options' => [],
    ]);

    (new ValidateStudentImportJob($import->id, $user->id))->handle();
    $import->refresh();
    $import->update(['status' => 'ready']);
    (new CommitStudentImportJob($import->id, $user->id))->handle();

    // Exactly one guardian for all three
    expect(Guardian::where('phone_e164', '+255712222222')->count())->toBe(1);
    $guardian = Guardian::where('phone_e164', '+255712222222')->first();
    foreach (['AMI001', 'AMI002', 'AMI003'] as $admNo) {
        $student = Student::where('admission_number', $admNo)->first();
        expect($student->guardians()->where('guardian_id', $guardian->id)->exists())->toBeTrue();
    }
});

// ── R5: Update contacts only never changes student fields ─────────────────────

test('update_contacts_only_never_changes_student_fields', function () {
    $year = makeYear();
    $class = makeClass($year);
    $user = importUser();

    $existing = Student::factory()->create([
        'admission_number' => 'AMI001',
        'first_name' => 'Original',
        'last_name' => 'Name',
    ]);

    $csv = "admission_number,first_name,last_name,date_of_birth,gender,class_name\n";
    $csv .= "AMI001,Changed,NameChanged,15/03/2015,F,Year 3 A\n";

    $file = csvUpload($csv);
    $path = $file->store('imports', 'private');

    $import = Import::create([
        'type' => 'students',
        'user_id' => $user->id,
        'original_filename' => 'test.csv',
        'stored_path' => $path,
        'status' => 'uploaded',
        'options' => ['update_contacts_only' => true],
    ]);

    (new ValidateStudentImportJob($import->id, $user->id))->handle();
    $import->refresh();

    $row = $import->rows()->first();
    expect($row->status)->toBe('update');

    // Now commit
    $import->update(['status' => 'ready']);
    (new CommitStudentImportJob($import->id, $user->id))->handle();

    // Student fields must not have changed
    $existing->refresh();
    expect($existing->first_name)->toBe('Original');
    expect($existing->last_name)->toBe('Name');
});

// ── R8: Commit twice is idempotent ────────────────────────────────────────────

test('commit_twice_is_idempotent', function () {
    $year = makeYear();
    $class = makeClass($year);
    $user = importUser();

    $csv = "admission_number,first_name,last_name,date_of_birth,gender,class_name\n";
    $csv .= "AMI001,Alice,Smith,15/03/2015,F,Year 3 A\n";

    $file = csvUpload($csv);
    $path = $file->store('imports', 'private');

    $import = Import::create([
        'type' => 'students',
        'user_id' => $user->id,
        'original_filename' => 'test.csv',
        'stored_path' => $path,
        'status' => 'uploaded',
        'options' => [],
    ]);

    (new ValidateStudentImportJob($import->id, $user->id))->handle();
    $import->refresh();
    $import->update(['status' => 'ready']);

    (new CommitStudentImportJob($import->id, $user->id))->handle();
    $countAfterFirst = Student::where('admission_number', 'AMI001')->count();
    expect($countAfterFirst)->toBe(1);

    // Run commit a second time — must not create a second student
    // Reset status to allow re-commit (simulates job retry)
    $import->update(['status' => 'ready']);
    (new CommitStudentImportJob($import->id, $user->id))->handle();

    expect(Student::where('admission_number', 'AMI001')->count())->toBe(1);
});

// ── R8: One failing row does not roll back others ────────────────────────────

test('one_failing_row_does_not_roll_back_the_others', function () {
    $year = makeYear();
    $class = makeClass($year);
    $user = importUser();

    // Manually create two rows — one good, one with a missing class_id (will fail StoreStudentAction)
    $import = Import::factory()->create([
        'user_id' => $user->id,
        'stored_path' => 'imports/dummy.csv',
        'status' => 'ready',
    ]);

    ImportRow::factory()->create([
        'import_id' => $import->id,
        'row_number' => 1,
        'status' => 'new',
        'payload' => [
            'admission_number' => 'GOOD001',
            'first_name' => 'Alice',
            'last_name' => 'Smith',
            'date_of_birth' => '2015-03-15',
            'gender' => 'F',
            'class_id' => $class->id,
            'nationality' => null,
            'house' => null,
        ],
    ]);

    ImportRow::factory()->create([
        'import_id' => $import->id,
        'row_number' => 2,
        'status' => 'new',
        'payload' => [
            'admission_number' => 'BAD001',
            'first_name' => 'Bob',
            'last_name' => 'Jones',
            'date_of_birth' => '2014-07-22',
            'gender' => 'M',
            'class_id' => 999999, // non-existent class — will throw
            'nationality' => null,
            'house' => null,
        ],
    ]);

    (new CommitStudentImportJob($import->id, $user->id))->handle();

    // Good row committed
    expect(Student::where('admission_number', 'GOOD001')->exists())->toBeTrue();
    // Bad row not committed
    expect(Student::where('admission_number', 'BAD001')->exists())->toBeFalse();

    $badRow = ImportRow::where('import_id', $import->id)->where('row_number', 2)->first();
    expect($badRow->status)->toBe('error');
});

// ── R7: Formula injection prefix in error report ─────────────────────────────

test('formula_injection_prefix_in_error_report', function () {
    $user = importUser();

    $import = Import::factory()->create([
        'user_id' => $user->id,
        'stored_path' => 'imports/dummy.csv',
        'status' => 'ready',
    ]);

    ImportRow::factory()->create([
        'import_id' => $import->id,
        'row_number' => 1,
        'status' => 'error',
        'payload' => [
            'admission_number' => '=FORMULA',
            'first_name' => '+Plus',
            'last_name' => 'Normal',
        ],
        'messages' => [['level' => 'error', 'text' => '-dangerous']],
    ]);

    $response = $this->actingAs($user)->get(route('imports.export-errors', $import));
    $response->assertStatus(200);
    $response->assertHeader('Content-Type', 'text/csv; charset=utf-8');

    $csv = $response->getContent();
    expect($csv)->toContain("'=FORMULA");
    expect($csv)->toContain("'+Plus");
});

// ── R2: Oversize or wrong type file refused ───────────────────────────────────

test('oversize_or_wrong_type_file_refused', function () {
    $user = importUser();

    // Wrong MIME type
    $wrongType = UploadedFile::fake()->create('students.pdf', 100, 'application/pdf');
    $this->actingAs($user)
        ->post(route('imports.students.store'), ['file' => $wrongType])
        ->assertSessionHasErrors('file');

    // Oversize
    $big = UploadedFile::fake()->create('students.csv', 6000, 'text/csv'); // 6 MB
    $this->actingAs($user)
        ->post(route('imports.students.store'), ['file' => $big])
        ->assertSessionHasErrors('file');
});

// ── R9: Preview and result not visible to another user ───────────────────────

test('preview_and_result_not_visible_to_another_user', function () {
    $owner = importUser();
    $other = User::factory()->create();

    $import = Import::factory()->create([
        'user_id' => $owner->id,
        'stored_path' => 'imports/dummy.csv',
        'status' => 'ready',
    ]);

    // Another user (non-admin) cannot view preview or result
    $this->actingAs($other)
        ->get(route('imports.show', $import))
        ->assertForbidden();

    $this->actingAs($other)
        ->get(route('imports.result', $import))
        ->assertForbidden();

    // Owner can view
    $this->actingAs($owner)
        ->get(route('imports.show', $import))
        ->assertOk();
});

// ── R10: Cleanup job removes files and payloads ───────────────────────────────

test('cleanup_job_removes_files_and_payloads', function () {
    $user = importUser();

    Storage::disk('private')->put('imports/old.csv', 'some,data');

    $import = Import::factory()->create([
        'user_id' => $user->id,
        'stored_path' => 'imports/old.csv',
        'status' => 'completed',
        'completed_at' => now()->subDays(31),
    ]);

    ImportRow::factory()->create([
        'import_id' => $import->id,
        'payload' => ['admission_number' => 'AMI001'],
        'status' => 'committed',
    ]);

    (new CleanupOldImportsJob)->handle();

    Storage::disk('private')->assertMissing('imports/old.csv');

    $row = ImportRow::where('import_id', $import->id)->first();
    expect($row->payload)->toBeNull();
});

// ── Real-disk: proves config/filesystems.php has a 'private' disk defined ────

test('real_disk_student_upload_stores_file_and_creates_import', function () {
    $tmpRoot = sys_get_temp_dir().'/amis_test_private_'.uniqid();
    mkdir($tmpRoot, 0777, true);
    config(['filesystems.disks.private.root' => $tmpRoot]);
    Storage::forgetDisk('private');

    try {
        $user = importUser();
        // UploadedFile::fake() lets us set the MIME explicitly; mimes:csv fails on
        // Windows with real finfo (returns text/plain). The disk under test is still real.
        $file = UploadedFile::fake()->create('students.csv', 1, 'text/csv');

        $response = $this->actingAs($user)
            ->post(route('imports.students.store'), ['file' => $file]);

        $response->assertSessionHasNoErrors();
        $import = Import::where('type', 'students')->latest()->first();
        expect($import)->not->toBeNull();
        expect(Storage::disk('private')->exists($import->stored_path))->toBeTrue();
    } finally {
        Storage::forgetDisk('private');
        array_map('unlink', glob("{$tmpRoot}/imports/*") ?: []);
        @rmdir("{$tmpRoot}/imports");
        @rmdir($tmpRoot);
    }
});

// ── New: DOB formats, name errors, multi-error rows, payload ─────────────────

dataset('dob_formats', [
    'DD/MM/YYYY zero-padded' => ['15/03/2015', '2015-03-15'],
    'D/M/YYYY single-digit' => ['1/3/2015',   '2015-03-01'],
    'ISO YYYY-MM-DD' => ['2015-03-15', '2015-03-15'],
    // 44927 = 2023-01-01 in Excel serial (1899-12-30 epoch + 44927 days)
    'Excel serial (44927)' => ['44927',      '2023-01-01'],
]);

test('dob_format_accepted', function (string $raw, string $expected) {
    $year = makeYear();
    $class = makeClass($year);
    $actor = importUser();

    $csv = "admission_number,first_name,last_name,date_of_birth,gender,class_name\n";
    $csv .= "AMI001,Test,Student,{$raw},M,Year 3 A\n";

    $import = Import::factory()->create([
        'type' => 'students', 'user_id' => $actor->id,
        'stored_path' => 'imports/students.csv',
        'options' => ['default_class_id' => null, 'update_contacts_only' => false],
    ]);
    Storage::disk('private')->put('imports/students.csv', $csv);

    (new ValidateStudentImportJob($import->id, $actor->id))->handle();

    $row = $import->rows()->first();
    expect($row->status)->not->toBe('error')
        ->and($row->payload['date_of_birth'])->toBe($expected);
})->with('dob_formats');

test('excel_serial_below_min_range_is_invalid_dob', function () {
    $year = makeYear();
    $class = makeClass($year);
    $actor = importUser();

    $csv = "admission_number,first_name,last_name,date_of_birth,gender,class_name\n";
    $csv .= "AMI001,Test,Student,9999,M,Year 3 A\n"; // 9999 < 10000

    $import = Import::factory()->create([
        'type' => 'students', 'user_id' => $actor->id,
        'stored_path' => 'imports/students.csv',
        'options' => ['default_class_id' => null, 'update_contacts_only' => false],
    ]);
    Storage::disk('private')->put('imports/students.csv', $csv);

    (new ValidateStudentImportJob($import->id, $actor->id))->handle();

    $row = $import->rows()->first();
    expect($row->status)->toBe('error');
    $texts = collect($row->messages)->pluck('text');
    expect($texts->contains(fn ($t) => str_contains($t, 'Cannot parse date')))->toBeTrue();
});

test('excel_serial_above_max_range_is_invalid_dob', function () {
    $year = makeYear();
    $class = makeClass($year);
    $actor = importUser();

    $csv = "admission_number,first_name,last_name,date_of_birth,gender,class_name\n";
    $csv .= "AMI001,Test,Student,60001,M,Year 3 A\n"; // 60001 > 60000

    $import = Import::factory()->create([
        'type' => 'students', 'user_id' => $actor->id,
        'stored_path' => 'imports/students.csv',
        'options' => ['default_class_id' => null, 'update_contacts_only' => false],
    ]);
    Storage::disk('private')->put('imports/students.csv', $csv);

    (new ValidateStudentImportJob($import->id, $actor->id))->handle();

    $row = $import->rows()->first();
    expect($row->status)->toBe('error');
    $texts = collect($row->messages)->pluck('text');
    expect($texts->contains(fn ($t) => str_contains($t, 'Cannot parse date')))->toBeTrue();
});

test('missing_first_name_produces_error', function () {
    $year = makeYear();
    $class = makeClass($year);
    $actor = importUser();

    $csv = "admission_number,first_name,last_name,date_of_birth,gender,class_name\n";
    $csv .= "AMI001,,Smith,15/03/2015,F,Year 3 A\n";

    $import = Import::factory()->create([
        'type' => 'students', 'user_id' => $actor->id,
        'stored_path' => 'imports/students.csv',
        'options' => ['default_class_id' => null, 'update_contacts_only' => false],
    ]);
    Storage::disk('private')->put('imports/students.csv', $csv);

    (new ValidateStudentImportJob($import->id, $actor->id))->handle();

    $row = $import->rows()->first();
    expect($row->status)->toBe('error');
    $texts = collect($row->messages)->pluck('text');
    expect($texts->contains('First name is required.'))->toBeTrue();
});

test('missing_last_name_produces_error', function () {
    $year = makeYear();
    $class = makeClass($year);
    $actor = importUser();

    $csv = "admission_number,first_name,last_name,date_of_birth,gender,class_name\n";
    $csv .= "AMI001,Alice,,15/03/2015,F,Year 3 A\n";

    $import = Import::factory()->create([
        'type' => 'students', 'user_id' => $actor->id,
        'stored_path' => 'imports/students.csv',
        'options' => ['default_class_id' => null, 'update_contacts_only' => false],
    ]);
    Storage::disk('private')->put('imports/students.csv', $csv);

    (new ValidateStudentImportJob($import->id, $actor->id))->handle();

    $row = $import->rows()->first();
    expect($row->status)->toBe('error');
    $texts = collect($row->messages)->pluck('text');
    expect($texts->contains('Last name is required.'))->toBeTrue();
});

test('row_with_multiple_problems_collects_all_errors', function () {
    $year = makeYear();
    $class = makeClass($year);
    $actor = importUser();

    // Missing first name AND unknown class — both should appear on the same row
    $csv = "admission_number,first_name,last_name,date_of_birth,gender,class_name\n";
    $csv .= "AMI001,,Smith,15/03/2015,F,NoSuchClass\n";

    $import = Import::factory()->create([
        'type' => 'students', 'user_id' => $actor->id,
        'stored_path' => 'imports/students.csv',
        'options' => ['default_class_id' => null, 'update_contacts_only' => false],
    ]);
    Storage::disk('private')->put('imports/students.csv', $csv);

    (new ValidateStudentImportJob($import->id, $actor->id))->handle();

    $row = $import->rows()->first();
    expect($row->status)->toBe('error');
    $texts = collect($row->messages)->pluck('text');
    expect($texts->contains('First name is required.'))->toBeTrue();
    expect($texts->contains(fn ($t) => str_contains($t, 'not found')))->toBeTrue();
});

test('student_validate_payload_has_admission_number_and_names', function () {
    $year = makeYear();
    $class = makeClass($year);
    $actor = importUser();

    $csv = "admission_number,first_name,last_name,date_of_birth,gender,class_name\n";
    $csv .= "AMI001,Alice,Smith,15/03/2015,F,Year 3 A\n";

    $import = Import::factory()->create([
        'type' => 'students', 'user_id' => $actor->id,
        'stored_path' => 'imports/students.csv',
        'options' => ['default_class_id' => null, 'update_contacts_only' => false],
    ]);
    Storage::disk('private')->put('imports/students.csv', $csv);

    (new ValidateStudentImportJob($import->id, $actor->id))->handle();

    $row = $import->rows()->first();
    expect($row->payload)->toHaveKey('admission_number')
        ->and($row->payload)->toHaveKey('first_name')
        ->and($row->payload)->toHaveKey('last_name');
});

test('old_student_import_address_leads_to_the_students_list_with_the_popup_open', function () {
    $this->actingAs(importUser())->get('/imports/students/create')
        ->assertRedirect(route('students.index', ['import' => 1]));
});

test('students_list_offers_the_import_button_only_to_those_who_may_import', function () {
    $this->actingAs(importUser())->get(route('students.index'))
        ->assertInertia(fn ($page) => $page->where('canImport', true));

    $viewer = User::factory()->create();
    $viewer->givePermissionTo('students.view');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $this->actingAs($viewer)->get(route('students.index'))
        ->assertInertia(fn ($page) => $page->where('canImport', false));
});
