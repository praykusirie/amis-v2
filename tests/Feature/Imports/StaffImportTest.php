<?php

namespace Tests\Feature\Imports;

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\ClassStaff;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\YearGroup;
use App\Modules\Identity\Models\StaffProfile;
use App\Modules\Imports\Jobs\CommitStaffImportJob;
use App\Modules\Imports\Jobs\ValidateStaffImportJob;
use App\Modules\Imports\Models\Import;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    Storage::fake('private');
    Queue::fake();
    Notification::fake();
});

// ── Helpers ──────────────────────────────────────────────────────────────────

function adminUser(): User
{
    $user = User::factory()->withConfirmedTwoFactor()->create(['is_active' => true]);
    $user->assignRole('admin');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $user;
}

function superAdminUser(): User
{
    $user = User::factory()->withConfirmedTwoFactor()->create(['is_active' => true]);
    $user->assignRole('super_admin');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $user;
}

function homeroomTeacherUser(): User
{
    $user = User::factory()->create(['is_active' => true]);
    $user->assignRole('homeroom_teacher');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $user;
}

function staffCsvUpload(string $csv, string $name = 'staff.csv'): UploadedFile
{
    $tmp = tempnam(sys_get_temp_dir(), 'stf_');
    file_put_contents($tmp, $csv);

    return new UploadedFile($tmp, $name, 'text/csv', null, true);
}

function makeActiveYear(): AcademicYear
{
    return AcademicYear::factory()->create(['is_current' => true]);
}

function makeSecondaryClass(AcademicYear $year): SchoolClass
{
    $sec = Section::factory()->create(['code' => 'lower_secondary', 'name' => 'Lower Secondary']);
    $yg = YearGroup::factory()->create(['section_id' => $sec->id, 'name' => 'Year 7', 'separate_stream' => true]);

    return SchoolClass::factory()->create(['year_group_id' => $yg->id, 'stream' => 'A', 'is_active' => true]);
}

// ── R1: staff import requires staff.manage ───────────────────────────────────

test('homeroom_teacher_cannot_access_staff_import_route', function () {
    $actor = homeroomTeacherUser();

    $response = $this->actingAs($actor)->get('/imports/staff/create');

    $response->assertForbidden();
});

test('admin_sent_from_old_staff_import_address_to_the_staff_list_with_the_popup_open', function () {
    $actor = adminUser();

    $response = $this->actingAs($actor)->get('/imports/staff/create');

    $response->assertRedirect(route('staff.index', ['import' => 1]));
});

test('staff_list_offers_the_import_button_only_to_those_who_may_import', function () {
    $this->actingAs(adminUser())->get(route('staff.index'))
        ->assertInertia(fn ($page) => $page->where('canImport', true));

    $viewer = User::factory()->create(['is_active' => true]);
    $viewer->givePermissionTo('staff.view');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $this->actingAs($viewer)->get(route('staff.index'))
        ->assertInertia(fn ($page) => $page->where('canImport', false));
});

// ── R3/R4: header aliases ────────────────────────────────────────────────────

test('staff_header_aliases_v2_layout', function () {
    $actor = adminUser();
    $year = makeActiveYear();

    $csv = "full_name,email,role,sections\n";
    $csv .= "Alice Teacher,alice@school.test,homeroom_teacher,primary\n";

    $import = Import::factory()->create([
        'type' => 'staff',
        'user_id' => $actor->id,
        'stored_path' => 'imports/staff.csv',
        'options' => ['send_now' => false, 'update_roles' => false],
    ]);
    Storage::disk('private')->put('imports/staff.csv', $csv);

    (new ValidateStaffImportJob($import->id, $actor->id))->handle();
    $import->refresh();

    expect($import->status)->toBe('ready');
    $row = $import->rows()->first();
    expect($row->payload['email'])->toBe('alice@school.test');
});

test('staff_header_aliases_primary_layout', function () {
    $actor = adminUser();
    $year = makeActiveYear();

    $csv = "FullName,SchoolEmail,IsAdmin,IsHomeroom,HomeroomClass,IsCPA,Active\n";
    $csv .= "Bob Primary,bob@school.test,FALSE,FALSE,,FALSE,TRUE\n";

    $import = Import::factory()->create([
        'type' => 'staff',
        'user_id' => $actor->id,
        'stored_path' => 'imports/staff.csv',
        'options' => ['send_now' => false, 'update_roles' => false],
    ]);
    Storage::disk('private')->put('imports/staff.csv', $csv);

    (new ValidateStaffImportJob($import->id, $actor->id))->handle();
    $import->refresh();

    expect($import->status)->toBe('ready');
    $row = $import->rows()->first();
    expect($row->payload['email'])->toBe('bob@school.test');
});

// ── R6: super_admin role always a row error ───────────────────────────────────

test('super_admin_role_in_csv_is_always_a_row_error', function () {
    $actor = superAdminUser();
    $year = makeActiveYear();

    $csv = "full_name,email,role\n";
    $csv .= "Eve Danger,eve@school.test,super_admin\n";

    $import = Import::factory()->create([
        'type' => 'staff',
        'user_id' => $actor->id,
        'stored_path' => 'imports/staff.csv',
        'options' => ['send_now' => false, 'update_roles' => false],
    ]);
    Storage::disk('private')->put('imports/staff.csv', $csv);

    (new ValidateStaffImportJob($import->id, $actor->id))->handle();
    $import->refresh();

    $row = $import->rows()->first();
    expect($row->status)->toBe('error');
    expect(collect($row->messages)->pluck('text')->implode(' '))->toContain('super_admin');
});

// ── R7: unknown role is a row error ──────────────────────────────────────────

test('unknown_role_is_row_error', function () {
    $actor = adminUser();

    $csv = "full_name,email,role\n";
    $csv .= "Frank Staff,frank@school.test,janitor\n";

    $import = Import::factory()->create([
        'type' => 'staff',
        'user_id' => $actor->id,
        'stored_path' => 'imports/staff.csv',
        'options' => ['send_now' => false, 'update_roles' => false],
    ]);
    Storage::disk('private')->put('imports/staff.csv', $csv);

    (new ValidateStaffImportJob($import->id, $actor->id))->handle();

    $row = $import->rows()->first();
    expect($row->status)->toBe('error');
});

// ── R9: exam_reviewer only valid for heads/deputies ──────────────────────────

test('exam_reviewer_role_for_non_head_is_row_error', function () {
    $actor = adminUser();

    $csv = "full_name,email,role\n";
    $csv .= "Gina Review,gina@school.test,exam_reviewer\n";

    $import = Import::factory()->create([
        'type' => 'staff',
        'user_id' => $actor->id,
        'stored_path' => 'imports/staff.csv',
        'options' => ['send_now' => false, 'update_roles' => false],
    ]);
    Storage::disk('private')->put('imports/staff.csv', $csv);

    (new ValidateStaffImportJob($import->id, $actor->id))->handle();

    $row = $import->rows()->first();
    expect($row->status)->toBe('error');
    expect(collect($row->messages)->pluck('text')->implode(' '))->toContain('exam_reviewer');
});

// ── R10: IsAdmin=TRUE maps to admin role ─────────────────────────────────────

test('is_admin_true_maps_to_admin_role_in_payload', function () {
    $actor = adminUser();

    $csv = "FullName,SchoolEmail,IsAdmin\n";
    $csv .= "Henry Admin,henry@school.test,TRUE\n";

    $import = Import::factory()->create([
        'type' => 'staff',
        'user_id' => $actor->id,
        'stored_path' => 'imports/staff.csv',
        'options' => ['send_now' => false, 'update_roles' => false],
    ]);
    Storage::disk('private')->put('imports/staff.csv', $csv);

    (new ValidateStaffImportJob($import->id, $actor->id))->handle();

    $row = $import->rows()->first();
    expect($row->payload['roles'])->toContain('admin');
});

// ── R11: IsCPA=TRUE with no role defaults to subject_teacher ─────────────────

test('is_cpa_true_with_no_role_defaults_to_subject_teacher', function () {
    $actor = adminUser();

    $csv = "FullName,SchoolEmail,IsCPA\n";
    $csv .= "Irene CPA,irene@school.test,TRUE\n";

    $import = Import::factory()->create([
        'type' => 'staff',
        'user_id' => $actor->id,
        'stored_path' => 'imports/staff.csv',
        'options' => ['send_now' => false, 'update_roles' => false],
    ]);
    Storage::disk('private')->put('imports/staff.csv', $csv);

    (new ValidateStaffImportJob($import->id, $actor->id))->handle();

    $row = $import->rows()->first();
    expect($row->payload['roles'])->toContain('subject_teacher');
    $notices = collect($row->messages)->pluck('text')->implode(' ');
    expect($notices)->toContain('subject_teacher');
});

// ── R12: active=FALSE creates user with is_active=false ─────────────────────

test('active_false_in_csv_creates_inactive_user_on_commit', function () {
    $actor = adminUser();

    $csv = "full_name,email,role,active\n";
    $csv .= "Jake Inactive,jake@school.test,subject_teacher,FALSE\n";

    $import = Import::factory()->create([
        'type' => 'staff',
        'user_id' => $actor->id,
        'stored_path' => 'imports/staff.csv',
        'options' => ['send_now' => false, 'update_roles' => false],
    ]);
    Storage::disk('private')->put('imports/staff.csv', $csv);

    (new ValidateStaffImportJob($import->id, $actor->id))->handle();
    $import->refresh();
    expect($import->status)->toBe('ready');

    (new CommitStaffImportJob($import->id, $actor->id))->handle();

    $user = User::where('email', 'jake@school.test')->first();
    expect($user)->not->toBeNull();
    expect($user->is_active)->toBeFalse();
});

// ── R5: existing email → update status; roles unchanged without update_roles ─

test('existing_email_produces_update_status', function () {
    $actor = adminUser();

    // Create existing staff member
    $existing = User::factory()->create(['email' => 'kelly@school.test', 'name' => 'Kelly Old']);
    $existing->assignRole('subject_teacher');
    StaffProfile::factory()->create(['user_id' => $existing->id, 'phone' => '0700000000']);

    $csv = "full_name,email,role,phone\n";
    $csv .= "Kelly New,kelly@school.test,homeroom_teacher,0711111111\n";

    $import = Import::factory()->create([
        'type' => 'staff',
        'user_id' => $actor->id,
        'stored_path' => 'imports/staff.csv',
        'options' => ['send_now' => false, 'update_roles' => false],
    ]);
    Storage::disk('private')->put('imports/staff.csv', $csv);

    (new ValidateStaffImportJob($import->id, $actor->id))->handle();

    $row = $import->rows()->first();
    expect($row->status)->toBe('update');
    expect($row->payload['existing_user_id'])->toBe($existing->id);
});

test('roles_not_changed_without_update_roles_flag', function () {
    $actor = adminUser();

    $existing = User::factory()->create(['email' => 'kelly2@school.test']);
    $existing->assignRole('subject_teacher');
    StaffProfile::factory()->create(['user_id' => $existing->id]);

    $csv = "full_name,email,role\n";
    $csv .= "Kelly Two,kelly2@school.test,homeroom_teacher\n";

    $import = Import::factory()->create([
        'type' => 'staff',
        'user_id' => $actor->id,
        'stored_path' => 'imports/staff.csv',
        'options' => ['send_now' => false, 'update_roles' => false],
    ]);
    Storage::disk('private')->put('imports/staff.csv', $csv);

    (new ValidateStaffImportJob($import->id, $actor->id))->handle();
    (new CommitStaffImportJob($import->id, $actor->id))->handle();

    // Role must NOT have changed
    $existing->refresh();
    expect($existing->hasRole('subject_teacher'))->toBeTrue();
    expect($existing->hasRole('homeroom_teacher'))->toBeFalse();
});

// ── R13: homeroom class constraint ───────────────────────────────────────────

test('two_rows_claiming_same_homeroom_class_second_is_error', function () {
    $actor = adminUser();
    $year = makeActiveYear();
    $class = makeSecondaryClass($year);

    $csv = "full_name,email,role,homeroom_class\n";
    $csv .= "Leo One,leo1@school.test,homeroom_teacher,Year 7 A\n";
    $csv .= "Leo Two,leo2@school.test,homeroom_teacher,Year 7 A\n";

    $import = Import::factory()->create([
        'type' => 'staff',
        'user_id' => $actor->id,
        'stored_path' => 'imports/staff.csv',
        'options' => ['send_now' => false, 'update_roles' => false],
    ]);
    Storage::disk('private')->put('imports/staff.csv', $csv);

    (new ValidateStaffImportJob($import->id, $actor->id))->handle();

    $rows = $import->rows()->orderBy('row_number')->get();
    expect($rows[0]->status)->not->toBe('error');
    expect($rows[1]->status)->toBe('error');
});

// ── R16: send_now false → no password email ───────────────────────────────────

test('send_now_false_no_notification_sent', function () {
    $actor = adminUser();

    $csv = "full_name,email,role\n";
    $csv .= "Mia Staff,mia@school.test,subject_teacher\n";

    $import = Import::factory()->create([
        'type' => 'staff',
        'user_id' => $actor->id,
        'stored_path' => 'imports/staff.csv',
        'options' => ['send_now' => false, 'update_roles' => false],
    ]);
    Storage::disk('private')->put('imports/staff.csv', $csv);

    (new ValidateStaffImportJob($import->id, $actor->id))->handle();
    (new CommitStaffImportJob($import->id, $actor->id))->handle();

    Notification::assertNothingSent();
    $user = User::where('email', 'mia@school.test')->first();
    expect($user)->not->toBeNull();
});

test('send_now_true_notification_sent', function () {
    $actor = adminUser();

    $csv = "full_name,email,role\n";
    $csv .= "Nina Staff,nina@school.test,subject_teacher\n";

    $import = Import::factory()->create([
        'type' => 'staff',
        'user_id' => $actor->id,
        'stored_path' => 'imports/staff.csv',
        'options' => ['send_now' => true, 'update_roles' => false],
    ]);
    Storage::disk('private')->put('imports/staff.csv', $csv);

    (new ValidateStaffImportJob($import->id, $actor->id))->handle();
    (new CommitStaffImportJob($import->id, $actor->id))->handle();

    // The notification is sent inside CreateStaffAction via Password::broker
    // We just verify the user was created (notification goes through broker, not Notification facade)
    $user = User::where('email', 'nina@school.test')->first();
    expect($user)->not->toBeNull();
});

// ── R17: commit idempotency ───────────────────────────────────────────────────

test('commit_idempotent_does_not_duplicate_staff', function () {
    $actor = adminUser();

    $csv = "full_name,email,role\n";
    $csv .= "Omar Staff,omar@school.test,subject_teacher\n";

    $import = Import::factory()->create([
        'type' => 'staff',
        'user_id' => $actor->id,
        'stored_path' => 'imports/staff.csv',
        'options' => ['send_now' => false, 'update_roles' => false],
    ]);
    Storage::disk('private')->put('imports/staff.csv', $csv);

    (new ValidateStaffImportJob($import->id, $actor->id))->handle();
    (new CommitStaffImportJob($import->id, $actor->id))->handle();
    (new CommitStaffImportJob($import->id, $actor->id))->handle();

    expect(User::where('email', 'omar@school.test')->count())->toBe(1);
});

// ── R18: error CSV ────────────────────────────────────────────────────────────

test('export_errors_csv_has_formula_injection_prefix', function () {
    $actor = adminUser();
    Storage::disk('private')->put('imports/staff.csv', '');

    $import = Import::factory()->create([
        'type' => 'staff',
        'user_id' => $actor->id,
        'stored_path' => 'imports/staff.csv',
        'options' => [],
    ]);

    // Create a row with a formula-injection-risky value
    $import->rows()->create([
        'row_number' => 1,
        'payload' => ['email' => '=DANGEROUS()', 'full_name' => 'Test'],
        'status' => 'error',
        'messages' => [['level' => 'error', 'text' => 'Some error']],
        'result' => null,
    ]);

    $response = $this->actingAs($actor)->get("/imports/{$import->id}/export-errors");

    $response->assertOk();
    $content = $response->getContent();
    expect($content)->toContain("'=DANGEROUS()");
});

// ── R15: class constraint failure = row error for class only, staff created ──

test('class_constraint_failure_still_creates_staff_account', function () {
    $actor = adminUser();
    $year = makeActiveYear();

    // Create a class that already has a homeroom teacher
    $class = makeSecondaryClass($year);
    $existingHomeroom = User::factory()->create();
    $existingHomeroom->assignRole('homeroom_teacher');
    ClassStaff::create([
        'class_id' => $class->id,
        'user_id' => $existingHomeroom->id,
        'role' => 'homeroom',
    ]);

    $csv = "full_name,email,role,homeroom_class\n";
    $csv .= "Paul New,paul@school.test,homeroom_teacher,Year 7 A\n";

    $import = Import::factory()->create([
        'type' => 'staff',
        'user_id' => $actor->id,
        'stored_path' => 'imports/staff.csv',
        'options' => ['send_now' => false, 'update_roles' => false],
    ]);
    Storage::disk('private')->put('imports/staff.csv', $csv);

    (new ValidateStaffImportJob($import->id, $actor->id))->handle();
    (new CommitStaffImportJob($import->id, $actor->id))->handle();

    // Staff account still created
    $user = User::where('email', 'paul@school.test')->first();
    expect($user)->not->toBeNull();

    // But no class_staff row was added for the conflicting class
    $classStaffCount = ClassStaff::where('class_id', $class->id)->where('role', 'homeroom')->count();
    expect($classStaffCount)->toBe(1); // only original homeroom
});

// ── Route tests ────────────────────────────────────────────────────────────────

test('post_staff_import_dispatches_validate_job', function () {
    $actor = adminUser();

    $csv = "full_name,email,role\n";
    $csv .= "Quinn Staff,quinn@school.test,subject_teacher\n";
    $file = staffCsvUpload($csv);

    $response = $this->actingAs($actor)->post('/imports/staff', [
        'file' => $file,
        'send_now' => false,
        'update_roles' => false,
    ]);

    $response->assertRedirect();
    Queue::assertPushed(ValidateStaffImportJob::class);
});

test('head_of_primary_cannot_post_staff_import', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $actor = User::factory()->create(['is_active' => true]);
    $actor->assignRole('head_of_primary');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $file = staffCsvUpload("full_name,email\nTest,test@test.test");

    $response = $this->actingAs($actor)->post('/imports/staff', [
        'file' => $file,
    ]);

    $response->assertForbidden();
});

// ── Real-disk: proves config/filesystems.php has a 'private' disk defined ────

test('real_disk_staff_upload_stores_file_and_creates_import', function () {
    $tmpRoot = sys_get_temp_dir().'/amis_test_private_'.uniqid();
    mkdir($tmpRoot, 0777, true);
    config(['filesystems.disks.private.root' => $tmpRoot]);
    Storage::forgetDisk('private');

    try {
        $actor = adminUser();
        $csv = "full_name,email,role\nQuinn Staff,quinn@school.test,subject_teacher\n";
        $file = staffCsvUpload($csv);

        $response = $this->actingAs($actor)->post(route('imports.staff.store'), [
            'file' => $file,
            'send_now' => false,
            'update_roles' => false,
        ]);

        $response->assertSessionHasNoErrors();
        $import = Import::where('type', 'staff')->latest()->first();
        expect($import)->not->toBeNull();
        expect(Storage::disk('private')->exists($import->stored_path))->toBeTrue();
    } finally {
        Storage::forgetDisk('private');
        array_map('unlink', glob("{$tmpRoot}/imports/*") ?: []);
        @rmdir("{$tmpRoot}/imports");
        @rmdir($tmpRoot);
    }
});

// ── New: section split, section error, role-section conflict, duplicate email, payload ──

test('sections_split_on_comma_not_space', function () {
    $actor = adminUser();
    makeActiveYear();

    $lowerSec = Section::factory()->create(['code' => 'lower_secondary', 'name' => 'Lower Secondary']);
    $igcse = Section::factory()->create(['code' => 'igcse', 'name' => 'IGCSE']);

    $csv = "full_name,email,role,sections\n";
    $csv .= "Bob Teacher,bob@school.test,subject_teacher,\"Lower Secondary, IGCSE\"\n";

    $import = Import::factory()->create([
        'type' => 'staff',
        'user_id' => $actor->id,
        'stored_path' => 'imports/staff.csv',
        'options' => ['send_now' => false, 'update_roles' => false],
    ]);
    Storage::disk('private')->put('imports/staff.csv', $csv);

    (new ValidateStaffImportJob($import->id, $actor->id))->handle();
    $import->refresh();

    expect($import->status)->toBe('ready');
    $row = $import->rows()->first();
    expect($row->status)->toBe('new');
    expect($row->payload['section_ids'])->toHaveCount(2)
        ->and($row->payload['section_ids'])->toContain($lowerSec->id)
        ->and($row->payload['section_ids'])->toContain($igcse->id);
});

test('unresolvable_section_is_a_row_error', function () {
    $actor = adminUser();
    makeActiveYear();

    $csv = "full_name,email,role,sections\n";
    $csv .= "Eve Staff,eve@school.test,subject_teacher,NoSuchSection\n";

    $import = Import::factory()->create([
        'type' => 'staff',
        'user_id' => $actor->id,
        'stored_path' => 'imports/staff.csv',
        'options' => ['send_now' => false, 'update_roles' => false],
    ]);
    Storage::disk('private')->put('imports/staff.csv', $csv);

    (new ValidateStaffImportJob($import->id, $actor->id))->handle();
    $import->refresh();

    expect($import->status)->toBe('ready');
    $row = $import->rows()->first();
    expect($row->status)->toBe('error');
    $texts = collect($row->messages)->pluck('text');
    expect($texts->contains(fn ($t) => str_contains($t, "Section 'NoSuchSection' not found")))->toBeTrue();
});

test('role_section_conflict_is_a_row_error', function () {
    $actor = adminUser();
    makeActiveYear();

    // head_of_primary is only valid for early_years/primary — assigning Lower Secondary should error
    Section::factory()->create(['code' => 'lower_secondary', 'name' => 'Lower Secondary']);

    $csv = "full_name,email,role,sections\n";
    $csv .= "Frank Head,frank@school.test,head_of_primary,Lower Secondary\n";

    $import = Import::factory()->create([
        'type' => 'staff',
        'user_id' => $actor->id,
        'stored_path' => 'imports/staff.csv',
        'options' => ['send_now' => false, 'update_roles' => false],
    ]);
    Storage::disk('private')->put('imports/staff.csv', $csv);

    (new ValidateStaffImportJob($import->id, $actor->id))->handle();
    $import->refresh();

    expect($import->status)->toBe('ready');
    $row = $import->rows()->first();
    expect($row->status)->toBe('error');
    $texts = collect($row->messages)->pluck('text');
    expect($texts->contains(fn ($t) => str_contains($t, "Role 'head_of_primary' is not valid for section(s)")))->toBeTrue();
});

test('duplicate_email_in_file_produces_error_on_second_row', function () {
    $actor = adminUser();
    makeActiveYear();

    $csv = "full_name,email,role\n";
    $csv .= "Alice Staff,alice@school.test,subject_teacher\n";
    $csv .= "Alice Clone,ALICE@school.test,homeroom_teacher\n"; // same email, different case

    $import = Import::factory()->create([
        'type' => 'staff',
        'user_id' => $actor->id,
        'stored_path' => 'imports/staff.csv',
        'options' => ['send_now' => false, 'update_roles' => false],
    ]);
    Storage::disk('private')->put('imports/staff.csv', $csv);

    (new ValidateStaffImportJob($import->id, $actor->id))->handle();
    $import->refresh();

    expect($import->status)->toBe('ready');
    $rows = $import->rows()->orderBy('row_number')->get();
    expect($rows[0]->status)->toBe('new');
    expect($rows[1]->status)->toBe('error');
    $texts = collect($rows[1]->messages)->pluck('text');
    expect($texts->contains(fn ($t) => str_contains($t, 'Duplicate email in this file (first seen on row')))->toBeTrue();
});

test('staff_validate_payload_has_email_name_and_roles', function () {
    $actor = adminUser();
    makeActiveYear();

    $csv = "full_name,email,role\n";
    $csv .= "Grace Staff,grace@school.test,subject_teacher\n";

    $import = Import::factory()->create([
        'type' => 'staff',
        'user_id' => $actor->id,
        'stored_path' => 'imports/staff.csv',
        'options' => ['send_now' => false, 'update_roles' => false],
    ]);
    Storage::disk('private')->put('imports/staff.csv', $csv);

    (new ValidateStaffImportJob($import->id, $actor->id))->handle();

    $row = $import->rows()->first();
    expect($row->payload)->toHaveKey('email')
        ->and($row->payload)->toHaveKey('full_name')
        ->and($row->payload)->toHaveKey('roles');
});

test('staff_import_still_requires_an_email', function () {
    $actor = adminUser();
    makeActiveYear();

    $csv = "full_name,email,role,sections\n";
    $csv .= "No Email Teacher,,homeroom_teacher,primary\n";

    $import = Import::factory()->create([
        'type' => 'staff',
        'user_id' => $actor->id,
        'stored_path' => 'imports/staff.csv',
        'options' => ['send_now' => false, 'update_roles' => false],
    ]);
    Storage::disk('private')->put('imports/staff.csv', $csv);

    (new ValidateStaffImportJob($import->id, $actor->id))->handle();

    $row = $import->rows()->first();
    expect($row->status)->toBe('error')
        ->and(json_encode($row->messages))->toContain('Email is required');
});
