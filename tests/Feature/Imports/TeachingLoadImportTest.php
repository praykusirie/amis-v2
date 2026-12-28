<?php

namespace Tests\Feature\Imports;

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\TeacherAssignment;
use App\Modules\Core\Models\YearGroup;
use App\Modules\Imports\Jobs\CommitTeachingLoadImportJob;
use App\Modules\Imports\Jobs\ValidateTeachingLoadImportJob;
use App\Modules\Imports\Models\Import;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    Storage::fake('private');
    Queue::fake();
});

// ── Helpers ──────────────────────────────────────────────────────────────────

function tlAdminUser(): User
{
    $user = User::factory()->withConfirmedTwoFactor()->create(['is_active' => true]);
    $user->assignRole('admin');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $user;
}

function tlHeadPrimaryUser(array $sectionIds = []): User
{
    $user = User::factory()->create(['is_active' => true]);
    $user->assignRole('head_of_primary');
    if (! empty($sectionIds)) {
        $user->sections()->sync($sectionIds);
    }
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $user;
}

function tlDeputyUser(): User
{
    $user = User::factory()->create(['is_active' => true]);
    $user->assignRole('deputy_lower_secondary');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $user;
}

function tlCsvUpload(string $csv, string $name = 'load.csv'): UploadedFile
{
    $tmp = tempnam(sys_get_temp_dir(), 'tl_');
    file_put_contents($tmp, $csv);

    return new UploadedFile($tmp, $name, 'text/csv', null, true);
}

function makePrimaryScene(): array
{
    $year = AcademicYear::factory()->create(['is_current' => true]);
    $sec = Section::factory()->create(['code' => 'primary', 'name' => 'Primary']);
    $yg = YearGroup::factory()->create(['section_id' => $sec->id, 'name' => 'Year 3', 'separate_stream' => true]);
    $class = SchoolClass::factory()->create(['year_group_id' => $yg->id, 'stream' => 'A', 'is_active' => true]);
    $teacher = User::factory()->create(['is_active' => true, 'name' => 'Alice Teacher']);
    $teacher->assignRole('subject_teacher');
    $subject = Subject::factory()->create(['section_id' => $sec->id, 'name' => 'Mathematics', 'is_active' => true]);

    return compact('year', 'sec', 'yg', 'class', 'teacher', 'subject');
}

// ── R20: teaching_load.manage required; deputies denied ──────────────────────

test('deputy_cannot_access_teaching_load_import_route', function () {
    $actor = tlDeputyUser();

    $response = $this->actingAs($actor)->get('/imports/teaching-load/create');

    $response->assertForbidden();
});

test('admin_sent_from_old_teaching_load_address_to_the_assignments_list_with_the_popup_open', function () {
    $actor = tlAdminUser();

    $response = $this->actingAs($actor)->get('/imports/teaching-load/create');

    $response->assertRedirect(route('teacher-assignments.index', ['import' => 1]));
});

test('assignments_list_offers_the_import_button_to_those_who_may_import', function () {
    $this->actingAs(tlAdminUser())->get(route('teacher-assignments.index'))
        ->assertInertia(fn ($page) => $page->where('canImport', true));
});

test('head_of_secondary_can_access_teaching_load_import_route', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $sec = Section::factory()->create(['code' => 'lower_secondary', 'name' => 'Lower Secondary']);
    $user = User::factory()->create(['is_active' => true]);
    $user->assignRole('head_of_secondary');
    $user->sections()->sync([$sec->id]);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $response = $this->actingAs($user)->get('/imports/teaching-load/create');

    // head_of_secondary has teaching_load.manage per seeder
    $response->assertRedirect(route('teacher-assignments.index', ['import' => 1]));
});

// ── R21: primary layout ───────────────────────────────────────────────────────

test('primary_layout_validates_correctly', function () {
    $actor = tlAdminUser();
    $scene = makePrimaryScene();

    $csv = "TeacherEmail,SubjectName,ClassName\n";
    $csv .= "{$scene['teacher']->email},Mathematics,Year 3 A\n";

    $import = Import::factory()->create([
        'type' => 'teaching_load',
        'user_id' => $actor->id,
        'stored_path' => 'imports/load.csv',
        'options' => [],
    ]);
    Storage::disk('private')->put('imports/load.csv', $csv);

    (new ValidateTeachingLoadImportJob($import->id, $actor->id))->handle();
    $import->refresh();

    expect($import->status)->toBe('ready');
    $row = $import->rows()->first();
    expect($row->status)->toBe('new');
    expect($row->payload['teacher_id'])->toBe($scene['teacher']->id);
    expect($row->payload['subject_id'])->toBe($scene['subject']->id);
    expect($row->payload['class_id'])->toBe($scene['class']->id);
});

// ── R22/R23: v1 layout with block parsing ────────────────────────────────────

test('v1_layout_block_parsing_and_expansion', function () {
    $actor = tlAdminUser();
    $year = AcademicYear::factory()->create(['is_current' => true]);
    $sec = Section::factory()->create(['code' => 'lower_secondary', 'name' => 'Lower Secondary']);
    $yg8 = YearGroup::factory()->create(['section_id' => $sec->id, 'name' => 'Year 8', 'separate_stream' => true]);
    $class8A = SchoolClass::factory()->create(['year_group_id' => $yg8->id, 'stream' => 'A', 'is_active' => true]);
    $class8B = SchoolClass::factory()->create(['year_group_id' => $yg8->id, 'stream' => 'B', 'is_active' => true]);
    $teacher = User::factory()->create(['is_active' => true, 'name' => 'Bob Secondary']);
    $teacher->assignRole('subject_teacher');
    $subject = Subject::factory()->create(['section_id' => $sec->id, 'name' => 'Swahili', 'is_active' => true]);

    $csv = "S/N,TEACHERS NAME,SUBJECTS\n";
    $csv .= "1,Mr. Bob Secondary,Swahili 8A\n";
    $csv .= ",,Swahili 8B\n"; // continuation row

    $import = Import::factory()->create([
        'type' => 'teaching_load',
        'user_id' => $actor->id,
        'stored_path' => 'imports/load.csv',
        'options' => [],
    ]);
    Storage::disk('private')->put('imports/load.csv', $csv);

    (new ValidateTeachingLoadImportJob($import->id, $actor->id))->handle();
    $import->refresh();

    expect($import->status)->toBe('ready');
    $rows = $import->rows()->where('status', 'new')->get();
    expect($rows->count())->toBe(2); // one for each class
});

// ── R24: teacher not found → row error ───────────────────────────────────────

test('unknown_teacher_email_is_row_error', function () {
    $actor = tlAdminUser();
    $scene = makePrimaryScene();

    $csv = "TeacherEmail,SubjectName,ClassName\n";
    $csv .= "nobody@school.test,Mathematics,Year 3 A\n";

    $import = Import::factory()->create([
        'type' => 'teaching_load',
        'user_id' => $actor->id,
        'stored_path' => 'imports/load.csv',
        'options' => [],
    ]);
    Storage::disk('private')->put('imports/load.csv', $csv);

    (new ValidateTeachingLoadImportJob($import->id, $actor->id))->handle();

    $row = $import->rows()->first();
    expect($row->status)->toBe('error');
    expect(collect($row->messages)->pluck('text')->implode(' '))->toContain('teacher');
});

test('ambiguous_teacher_name_is_row_error', function () {
    $actor = tlAdminUser();
    $year = AcademicYear::factory()->create(['is_current' => true]);
    $sec = Section::factory()->create(['code' => 'lower_secondary', 'name' => 'Lower Secondary']);
    $yg = YearGroup::factory()->create(['section_id' => $sec->id, 'name' => 'Year 7', 'separate_stream' => true]);
    $class = SchoolClass::factory()->create(['year_group_id' => $yg->id, 'stream' => 'A', 'is_active' => true]);
    $subject = Subject::factory()->create(['section_id' => $sec->id, 'name' => 'History', 'is_active' => true]);

    // Two teachers with same name
    $t1 = User::factory()->create(['is_active' => true, 'name' => 'Chris Duplicate']);
    $t1->assignRole('subject_teacher');
    $t2 = User::factory()->create(['is_active' => true, 'name' => 'Chris Duplicate']);
    $t2->assignRole('subject_teacher');

    $csv = "S/N,TEACHERS NAME,SUBJECTS\n";
    $csv .= "1,Chris Duplicate,History Year 7 A\n";

    $import = Import::factory()->create([
        'type' => 'teaching_load',
        'user_id' => $actor->id,
        'stored_path' => 'imports/load.csv',
        'options' => [],
    ]);
    Storage::disk('private')->put('imports/load.csv', $csv);

    (new ValidateTeachingLoadImportJob($import->id, $actor->id))->handle();

    $row = $import->rows()->first();
    expect($row->status)->toBe('error');
    expect(collect($row->messages)->pluck('text')->implode(' '))->toContain('ambiguous');
});

// ── R25: subject not found → row error ───────────────────────────────────────

test('unknown_subject_is_row_error', function () {
    $actor = tlAdminUser();
    $scene = makePrimaryScene();

    $csv = "TeacherEmail,SubjectName,ClassName\n";
    $csv .= "{$scene['teacher']->email},Alchemy,Year 3 A\n";

    $import = Import::factory()->create([
        'type' => 'teaching_load',
        'user_id' => $actor->id,
        'stored_path' => 'imports/load.csv',
        'options' => [],
    ]);
    Storage::disk('private')->put('imports/load.csv', $csv);

    (new ValidateTeachingLoadImportJob($import->id, $actor->id))->handle();

    $row = $import->rows()->first();
    expect($row->status)->toBe('error');
});

// ── R25: subject alias resolves correctly ─────────────────────────────────────

test('subject_alias_maths_resolves_to_mathematics', function () {
    $actor = tlAdminUser();
    $scene = makePrimaryScene(); // scene has 'Mathematics' subject

    $csv = "TeacherEmail,SubjectName,ClassName\n";
    $csv .= "{$scene['teacher']->email},Maths,Year 3 A\n";

    $import = Import::factory()->create([
        'type' => 'teaching_load',
        'user_id' => $actor->id,
        'stored_path' => 'imports/load.csv',
        'options' => [],
    ]);
    Storage::disk('private')->put('imports/load.csv', $csv);

    (new ValidateTeachingLoadImportJob($import->id, $actor->id))->handle();

    $row = $import->rows()->first();
    expect($row->status)->toBe('new');
    expect($row->payload['subject_id'])->toBe($scene['subject']->id);
});

// ── R27: sectionless head → whole import fails ───────────────────────────────

test('sectionless_head_fails_whole_import', function () {
    $actor = tlHeadPrimaryUser([]); // no sections

    $csv = "TeacherEmail,SubjectName,ClassName\n";
    $csv .= "someone@school.test,Math,Class A\n";

    $import = Import::factory()->create([
        'type' => 'teaching_load',
        'user_id' => $actor->id,
        'stored_path' => 'imports/load.csv',
        'options' => [],
    ]);
    Storage::disk('private')->put('imports/load.csv', $csv);

    (new ValidateTeachingLoadImportJob($import->id, $actor->id))->handle();
    $import->refresh();

    expect($import->status)->toBe('failed');
});

// ── R28: duplicate assignment → skipped status ───────────────────────────────

test('duplicate_assignment_produces_skipped_status', function () {
    $actor = tlAdminUser();
    $scene = makePrimaryScene();

    // Pre-create the assignment
    TeacherAssignment::create([
        'user_id' => $scene['teacher']->id,
        'class_id' => $scene['class']->id,
        'subject_id' => $scene['subject']->id,
        'academic_year_id' => $scene['year']->id,
    ]);

    $csv = "TeacherEmail,SubjectName,ClassName\n";
    $csv .= "{$scene['teacher']->email},Mathematics,Year 3 A\n";

    $import = Import::factory()->create([
        'type' => 'teaching_load',
        'user_id' => $actor->id,
        'stored_path' => 'imports/load.csv',
        'options' => [],
    ]);
    Storage::disk('private')->put('imports/load.csv', $csv);

    (new ValidateTeachingLoadImportJob($import->id, $actor->id))->handle();

    $row = $import->rows()->first();
    expect($row->status)->toBe('duplicate');
});

// ── R29: commit writes teacher_assignments with academic_year_id ──────────────

test('commit_writes_teacher_assignment_with_academic_year_id', function () {
    $actor = tlAdminUser();
    $scene = makePrimaryScene();

    $csv = "TeacherEmail,SubjectName,ClassName\n";
    $csv .= "{$scene['teacher']->email},Mathematics,Year 3 A\n";

    $import = Import::factory()->create([
        'type' => 'teaching_load',
        'user_id' => $actor->id,
        'stored_path' => 'imports/load.csv',
        'options' => [],
    ]);
    Storage::disk('private')->put('imports/load.csv', $csv);

    (new ValidateTeachingLoadImportJob($import->id, $actor->id))->handle();
    (new CommitTeachingLoadImportJob($import->id, $actor->id))->handle();

    $assignment = TeacherAssignment::where([
        'user_id' => $scene['teacher']->id,
        'class_id' => $scene['class']->id,
        'subject_id' => $scene['subject']->id,
        'academic_year_id' => $scene['year']->id,
    ])->first();

    expect($assignment)->not->toBeNull();
});

// ── R30: commit idempotency ───────────────────────────────────────────────────

test('teaching_load_commit_idempotent', function () {
    $actor = tlAdminUser();
    $scene = makePrimaryScene();

    $csv = "TeacherEmail,SubjectName,ClassName\n";
    $csv .= "{$scene['teacher']->email},Mathematics,Year 3 A\n";

    $import = Import::factory()->create([
        'type' => 'teaching_load',
        'user_id' => $actor->id,
        'stored_path' => 'imports/load.csv',
        'options' => [],
    ]);
    Storage::disk('private')->put('imports/load.csv', $csv);

    (new ValidateTeachingLoadImportJob($import->id, $actor->id))->handle();
    (new CommitTeachingLoadImportJob($import->id, $actor->id))->handle();
    (new CommitTeachingLoadImportJob($import->id, $actor->id))->handle();

    expect(TeacherAssignment::where([
        'user_id' => $scene['teacher']->id,
        'class_id' => $scene['class']->id,
        'subject_id' => $scene['subject']->id,
        'academic_year_id' => $scene['year']->id,
    ])->count())->toBe(1);
});

// ── R34: section scope for head_of_primary ───────────────────────────────────

test('head_of_primary_cannot_import_load_for_secondary_class', function () {
    $year = AcademicYear::factory()->create(['is_current' => true]);
    $primarySec = Section::factory()->create(['code' => 'primary', 'name' => 'Primary']);
    $secondarySec = Section::factory()->create(['code' => 'lower_secondary', 'name' => 'Lower Secondary']);
    $yg = YearGroup::factory()->create(['section_id' => $secondarySec->id, 'name' => 'Year 7', 'separate_stream' => true]);
    $class = SchoolClass::factory()->create(['year_group_id' => $yg->id, 'stream' => 'A', 'is_active' => true]);
    $subject = Subject::factory()->create(['section_id' => $secondarySec->id, 'name' => 'History', 'is_active' => true]);
    $teacher = User::factory()->create(['is_active' => true]);
    $teacher->assignRole('subject_teacher');

    $actor = tlHeadPrimaryUser([$primarySec->id]);

    $csv = "TeacherEmail,SubjectName,ClassName\n";
    $csv .= "{$teacher->email},History,Year 7 A\n";

    $import = Import::factory()->create([
        'type' => 'teaching_load',
        'user_id' => $actor->id,
        'stored_path' => 'imports/load.csv',
        'options' => [],
    ]);
    Storage::disk('private')->put('imports/load.csv', $csv);

    (new ValidateTeachingLoadImportJob($import->id, $actor->id))->handle();

    $row = $import->rows()->first();
    expect($row->status)->toBe('error');
});

// ── R35: deputies denied ─────────────────────────────────────────────────────

test('post_teaching_load_import_denied_for_deputy', function () {
    $actor = tlDeputyUser();
    $file = tlCsvUpload("TeacherEmail,SubjectName,ClassName\n");

    $response = $this->actingAs($actor)->post('/imports/teaching-load', ['file' => $file]);

    $response->assertForbidden();
});

// ── Route: dispatch job ───────────────────────────────────────────────────────

test('post_teaching_load_import_dispatches_validate_job', function () {
    $actor = tlAdminUser();
    $csv = "TeacherEmail,SubjectName,ClassName\n";
    $file = tlCsvUpload($csv);

    $response = $this->actingAs($actor)->post('/imports/teaching-load', ['file' => $file]);

    $response->assertRedirect();
    Queue::assertPushed(ValidateTeachingLoadImportJob::class);
});

// ── Real-disk: proves config/filesystems.php has a 'private' disk defined ────

test('real_disk_teaching_load_upload_stores_file_and_creates_import', function () {
    $tmpRoot = sys_get_temp_dir().'/amis_test_private_'.uniqid();
    mkdir($tmpRoot, 0777, true);
    config(['filesystems.disks.private.root' => $tmpRoot]);
    Storage::forgetDisk('private');

    try {
        $actor = tlAdminUser();
        $csv = "TeacherEmail,SubjectName,ClassName\n";
        $file = tlCsvUpload($csv);

        $response = $this->actingAs($actor)->post(route('imports.teaching-load.store'), ['file' => $file]);

        $response->assertSessionHasNoErrors();
        $import = Import::where('type', 'teaching_load')->latest()->first();
        expect($import)->not->toBeNull();
        expect(Storage::disk('private')->exists($import->stored_path))->toBeTrue();
    } finally {
        Storage::forgetDisk('private');
        array_map('unlink', glob("{$tmpRoot}/imports/*") ?: []);
        @rmdir("{$tmpRoot}/imports");
        @rmdir($tmpRoot);
    }
});

// ── New: row numbering, teacher-not-found full stop, payload fields ───────────

test('primary_layout_row_numbers_start_at_1', function () {
    $actor = tlAdminUser();
    $scene = makePrimaryScene();

    $csv = "TeacherEmail,SubjectName,ClassName\n";
    $csv .= "{$scene['teacher']->email},Mathematics,Year 3 A\n";
    $csv .= "{$scene['teacher']->email},Mathematics,Year 3 A\n"; // duplicate for second row

    $import = Import::factory()->create([
        'type' => 'teaching_load',
        'user_id' => $actor->id,
        'stored_path' => 'imports/load.csv',
        'options' => [],
    ]);
    Storage::disk('private')->put('imports/load.csv', $csv);

    (new ValidateTeachingLoadImportJob($import->id, $actor->id))->handle();

    $rows = $import->rows()->orderBy('row_number')->get();
    expect($rows->first()->row_number)->toBe(1);
    expect($rows->last()->row_number)->toBeGreaterThan(0);
});

test('primary_layout_teacher_not_found_message_ends_with_full_stop', function () {
    $actor = tlAdminUser();
    $scene = makePrimaryScene();

    $csv = "TeacherEmail,SubjectName,ClassName\n";
    $csv .= "nobody@school.test,Mathematics,Year 3 A\n";

    $import = Import::factory()->create([
        'type' => 'teaching_load',
        'user_id' => $actor->id,
        'stored_path' => 'imports/load.csv',
        'options' => [],
    ]);
    Storage::disk('private')->put('imports/load.csv', $csv);

    (new ValidateTeachingLoadImportJob($import->id, $actor->id))->handle();

    $row = $import->rows()->first();
    expect($row->status)->toBe('error');
    $texts = collect($row->messages)->pluck('text');
    $notFoundMsg = $texts->first(fn ($t) => str_contains($t, 'not found') || str_contains($t, 'No teacher found'));
    expect($notFoundMsg)->not->toBeNull()
        ->and(str_ends_with($notFoundMsg, '.'))->toBeTrue();
});

test('v1_layout_teacher_not_found_message_ends_with_full_stop', function () {
    $actor = tlAdminUser();
    $scene = makePrimaryScene(); // creates Year 3 A, so class lookup succeeds

    // v1 layout: serial, teacher name, subject/class cell
    // "Mathematics 3A" parses as subject=Mathematics year=3 stream=A
    // Teacher name does not exist in DB → teacher-not-found error fires per row
    $csv = "S/N,TEACHERS NAME,SUBJECTS\n";
    $csv .= "1,Nobody Test Existing,Mathematics 3A\n";

    $import = Import::factory()->create([
        'type' => 'teaching_load',
        'user_id' => $actor->id,
        'stored_path' => 'imports/load.csv',
        'options' => [],
    ]);
    Storage::disk('private')->put('imports/load.csv', $csv);

    (new ValidateTeachingLoadImportJob($import->id, $actor->id))->handle();

    $row = $import->rows()->first();
    expect($row->status)->toBe('error');
    $texts = collect($row->messages)->pluck('text');
    $notFoundMsg = $texts->first(fn ($t) => str_contains($t, 'not found'));
    expect($notFoundMsg)->not->toBeNull()
        ->and(str_ends_with($notFoundMsg, '.'))->toBeTrue();
});

test('teaching_load_validate_payload_has_teacher_subject_class', function () {
    $actor = tlAdminUser();
    $scene = makePrimaryScene();

    $csv = "TeacherEmail,SubjectName,ClassName\n";
    $csv .= "{$scene['teacher']->email},Mathematics,Year 3 A\n";

    $import = Import::factory()->create([
        'type' => 'teaching_load',
        'user_id' => $actor->id,
        'stored_path' => 'imports/load.csv',
        'options' => [],
    ]);
    Storage::disk('private')->put('imports/load.csv', $csv);

    (new ValidateTeachingLoadImportJob($import->id, $actor->id))->handle();

    $row = $import->rows()->first();
    expect($row->payload)->toHaveKey('teacher_name')
        ->and($row->payload)->toHaveKey('subject_name')
        ->and($row->payload)->toHaveKey('class_name');
});
